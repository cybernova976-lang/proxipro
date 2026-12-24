<?php

namespace Tests\Feature\Pro;

use App\Models\PublisherWorkspace as Workspace;
use App\Models\User;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class PublisherWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const ADDRESS = 'owner@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'einvoicing.partner.pilot_ids' => ['publisher'],
            'einvoicing.partner.client_id' => 'client-test', 'einvoicing.partner.secret' => 'secret-test',
            'einvoicing.partner.receive' => false, 'einvoicing.partner.send' => false]);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function invitation(bool $resend = false): array
    {
        $this->artisan('einvoices:publisher', ['--invite' => self::ADDRESS, '--resend' => $resend])->assertSuccessful();
        $mail = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame(self::ADDRESS, $mail->getTo()[0]->getAddress());
        $this->assertCount(1, $mail->getTo());
        $this->assertStringContainsString(route('auth.publisher.show'), $mail->getHtmlBody());
        $this->assertSame(1, preg_match('/>([0-9]{8})</', $mail->getHtmlBody(), $found));
        $this->assertTrue(Hash::check($found[1], Workspace::sole()->code_hash));
        $this->assertNotSame(self::ADDRESS, DB::table('publisher_workspaces')->value('invited_email'));

        return ['email' => self::ADDRESS, 'code' => $found[1], 'password' => 'NewExample2026!',
            'password_confirmation' => 'NewExample2026!', 'terms' => 'on', 'pro_terms' => 'on'];
    }

    public function test_private_reservation_never_takes_over_an_existing_account_and_activation_is_single_use(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $other = User::factory()->create(['account_type' => 'professionnel', 'siret' => '99999999800011']);
        $before = DB::table('users')->orderBy('id')->get()->toArray();
        $this->artisan('einvoices:publisher')->assertSuccessful();
        $data = $this->invitation();
        $this->assertDatabaseCount('users', 2);
        $this->assertSame([], PartnerAccess::pilotIds());
        $this->actingAs($admin)->get(route('auth.publisher.show'))->assertOk()->assertSee('Une session est déjà ouverte')
            ->assertDontSee('name="password"', false)->assertDontSee(self::ADDRESS);
        $this->post(route('auth.publisher.activate'), $data)->assertForbidden();
        $this->assertAuthenticatedAs($admin);
        // Simulate a separate private window. A real logout would rotate the admin's remember token.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get(route('auth.publisher.show'))->assertOk()->assertDontSee(self::ADDRESS)
            ->assertDontSee($data['code'])->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $this->post(route('auth.publisher.activate'), $data)->assertRedirectToRoute('pro.einvoices.partner.index');
        $new = User::whereEmail(self::ADDRESS)->sole();
        $this->assertAuthenticatedAs($new);
        $this->assertTrue($new->isProfessionnel() && $new->hasAcceptedCurrentProTerms());
        $this->assertNotNull($new->terms_accepted_at);
        $this->assertFalse($new->isServiceProvider() || $new->profile_public || $new->isAdmin() || $new->identity_verified || $new->pro_verified);
        $this->assertNull($new->tva_number);
        $this->assertNull(Workspace::sole()->code_hash);
        $this->assertSame([(string) $new->id], PartnerAccess::pilotIds());
        $this->assertTrue(PartnerAccess::enabled($new));
        $this->assertFalse(PartnerAccess::enabled($other));
        $this->assertFalse(PartnerAccess::enabled($admin));
        $this->assertDatabaseCount('document_trials', 0);
        $this->assertDatabaseCount('electronic_documents', 0);
        $this->assertDatabaseCount('super_pdp_connections', 0);
        $this->assertEquals($before, DB::table('users')->whereIn('id', [$admin->id, $other->id])->orderBy('id')->get()->toArray());
        auth()->logout();
        $this->post(route('auth.publisher.activate'), $data)->assertSessionHasErrors('code');
        $this->artisan('einvoices:publisher', ['--invite' => self::ADDRESS, '--resend' => true])->assertFailed();
        $this->assertGuest();
        $this->assertDatabaseCount('users', 3);
        Http::assertNothingSent();
    }

    public function test_no_activation_for_wrong_code_missing_consent_expired_or_replaced_code(): void
    {
        $data = $this->invitation();
        $url = route('auth.publisher.activate');
        $this->post($url, ['terms' => false] + $data)->assertSessionHasErrors('terms')->assertSessionMissing('_old_input.code');
        $this->post($url, ['pro_terms' => false] + $data)->assertSessionHasErrors('pro_terms');
        $this->post($url, ['code' => '00000000'] + $data)->assertSessionHasErrors('code');
        $this->assertEquals(1, Workspace::sole()->failures);
        $this->travel(25)->hours();
        $this->post($url, $data)->assertSessionHasErrors('code');
        $this->artisan('einvoices:publisher', ['--invite' => 'other@example.test', '--resend' => true])->assertFailed();
        $new = $this->invitation(true);
        $this->post($url, $data)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->post($url, $new)->assertRedirectToRoute('pro.einvoices.partner.index');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_only_principal_can_see_pending_activation_and_rollout_without_email_or_code(): void
    {
        $data = $this->invitation();
        $this->actingAs(User::factory()->delegatedAdmin()->create())->get(route('admin.einvoices'))->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.einvoices'))->assertOk()
            ->assertSee('Pilote privé')->assertSee('Attendre que le destinataire active son espace privé')
            ->assertSee('Usage de l’API')->assertDontSee(self::ADDRESS)->assertDontSee($data['code']);
        Workspace::sole()->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Renouveler le code');
        Http::assertNothingSent();
    }

    public function test_cannot_reuse_email_or_siret_even_after_an_invitation_or_deletion(): void
    {
        $data = $this->invitation();
        $existing = User::factory()->create(['email' => self::ADDRESS]);
        $this->post(route('auth.publisher.activate'), $data)->assertSessionHasErrors('code');
        $existing->delete();
        $this->post(route('auth.publisher.activate'), $data)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNull(Workspace::sole()->user_id);
        $this->assertTrue($existing->fresh()->trashed());
        $this->assertSame(1, User::withTrashed()->count());
    }

    public function test_no_reservation_with_existing_siret_or_inconsistent_registration(): void
    {
        $member = User::factory()->create(['siret' => config('legal.siret')]);
        $this->artisan('einvoices:publisher', ['--invite' => self::ADDRESS])->assertFailed();
        $this->assertFalse(PartnerAccess::enabled($member));
        config(['legal.siret' => '99999999800011']);
        $this->artisan('einvoices:publisher')->assertFailed();
        $this->assertDatabaseCount('publisher_workspaces', 0);
    }

    public function test_publisher_requires_private_binding_explicit_consent_and_no_directory_change(): void
    {
        $this->post(route('auth.publisher.activate'), $this->invitation())->assertRedirectToRoute('pro.einvoices.partner.index');
        $owner = User::sole();
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Confirmez votre entreprise')
            ->assertSeeInOrder(['consulter et d’envoyer vos factures', 'gérer vos lignes d’annuaire', 'Je représente cette entreprise',
                'Vérification seule dans Prokejem', 'Continuer sur SUPER PDP'])
            ->assertDontSee('name="reception"', false)->assertDontSee('secret-test');
        $start = route('pro.einvoices.partner.start');
        $this->post($start)->assertSessionHasErrors('consent');
        $this->post($start, ['consent' => 'on', 'reception' => 1])->assertSessionHas('error');
        $redirect = $this->post($start, ['consent' => 'on'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(PartnerApi::HOST.'/oauth2/authorize?', $redirect);
        parse_str(parse_url($redirect, PHP_URL_QUERY), $args);
        $this->assertSame(substr($owner->siret, 0, 9), $args['superpdp_company_number']);
        $this->assertSame('send', $args['superpdp_send_and_receive']);
        $this->assertSame('S256', $args['code_challenge_method']);
        config(['einvoicing.partner.pilot_ids' => [(string) $owner->id]]);
        $this->assertFalse(PartnerAccess::enabled($owner));
        config(['einvoicing.partner.pilot_ids' => ['publisher']]);
        $owner->forceFill(['siret' => '99999999800011']);
        $this->assertFalse(PartnerAccess::enabled($owner));
        $owner->refresh()->forceFill(['email' => 'different@example.test']);
        $this->assertFalse(PartnerAccess::enabled($owner));
        $owner->refresh()->forceFill(['is_active' => false]);
        $this->assertFalse(PartnerAccess::enabled($owner));
        Http::assertNothingSent();
    }
}
