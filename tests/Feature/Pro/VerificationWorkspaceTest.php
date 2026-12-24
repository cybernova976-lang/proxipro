<?php

namespace Tests\Feature\Pro;

use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Models\VerificationWorkspace as Workspace;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerApi;
use App\Services\EInvoicing\PilotCandidate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class VerificationWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'separate@example.test';
    private const SIRET = '73282932000074';
    private const COMMAND = 'einvoices:verification-space';
    private User $admin;
    private Workspace $space;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'einvoicing.partner.pilot_ids' => ['publisher'],
            'einvoicing.partner.client_id' => 'app-testing', 'einvoicing.partner.secret' => 'secret-for-tests']);
        Http::preventStrayRequests();
        Http::fake([
            'recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
                'nom_complet' => 'Lou Exemple (Atelier Fictif)', 'nature_juridique' => '1000',
                'siren' => '732829320', 'etat_administratif' => 'A', 'statut_diffusion' => 'O',
                'siege' => ['siret' => self::SIRET, 'etat_administratif' => 'A', 'statut_diffusion_etablissement' => 'O',
                    'code_postal' => '97600', 'libelle_commune' => 'Mamoudzou', 'libelle_voie' => 'RUE EXEMPLE'],
            ]]]),
            PartnerApi::HOST.'/oauth2/token' => Http::response(['access_token' => 'local-only', 'refresh_token' => 'refresh-local-only', 'expires_in' => 1800]),
            PartnerApi::HOST.'/v1.beta/oauth2_sessions/me' => Http::response(['client_id' => 'app-testing',
                'company_verification_status' => 'verified', 'user_identity_verification_status' => 'verified']),
            PartnerApi::HOST.'/v1.beta/companies/me' => Http::response(['id' => 47, 'env' => 'production',
                'number' => '732829320', 'number_scheme' => 'fr_siren', 'formal_name' => 'Atelier Fictif']),
            PartnerApi::HOST.'/v1.beta/directory_entries' => Http::response(['data' => []]),
        ]);
        $this->admin = User::factory()->delegatedAdmin('view_stats')->create([
            'email' => 'existing@example.test', 'is_active' => true, 'siret' => '732 829 320 00074',
            'account_type' => 'professionnel', 'business_type' => 'entreprise',
        ]);
        $this->artisan(self::COMMAND, ['siret' => self::SIRET])->assertSuccessful();
        $this->space = Workspace::sole();
    }

    private function invitation(): array
    {
        config(['einvoicing.partner.pilot_ids' => ['publisher', $this->space->selection()]]);
        $this->artisan(self::COMMAND, ['siret' => self::SIRET, '--invite' => self::EMAIL])->assertSuccessful();
        $mail = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame(self::EMAIL, $mail->getTo()[0]->getAddress());
        $this->assertCount(1, $mail->getTo());
        $this->assertStringContainsString(route('auth.pilot.show', $this->space->id), $mail->getHtmlBody());
        $this->assertStringContainsString(self::SIRET, $mail->getHtmlBody());
        $this->assertSame(1, preg_match('/>([0-9]{8})</', $mail->getHtmlBody(), $found));
        $this->assertNotSame(self::EMAIL, DB::table('verification_workspaces')->value('invited_email'));
        $this->assertStringNotContainsString('Atelier Fictif', DB::table('verification_workspaces')->value('identity'));

        return ['email' => self::EMAIL, 'code' => $found[1], 'status' => 'ei', 'password' => 'NewExample2026!',
            'password_confirmation' => 'NewExample2026!', 'terms' => 'on', 'pro_terms' => 'on'];
    }

    public function test_private_activation_cannot_change_existing_login_or_grant_privileges(): void
    {
        $before = $this->admin->fresh()->getRawOriginal();
        $this->artisan(self::COMMAND, ['siret' => self::SIRET, '--invite' => self::EMAIL])->assertFailed();
        config(['einvoicing.partner.pilot_ids' => [$this->space->selection()]]);
        $this->artisan(self::COMMAND, ['siret' => self::SIRET, '--invite' => $this->admin->email])->assertFailed();
        $data = $this->invitation();
        $this->assertSame([], PartnerAccess::pilotIds());
        $this->assertFalse(PilotCandidate::isolation($this->space->fresh())['isolated']);
        $this->assertDatabaseCount('users', 1);
        $url = route('auth.pilot.show', $this->space->id);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertDontSee('name="password"', false);
        $this->post($url, $data)->assertForbidden();
        $this->assertAuthenticatedAs($this->admin);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertOk()->assertDontSee(self::EMAIL)->assertDontSee($data['code'])
            ->assertDontSee(self::SIRET)->assertDontSee('Atelier Fictif')->assertSee('Micro-entrepreneur')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Frame-Options', 'DENY');
        $this->post($url, ['status' => 'micro', 'role' => 'admin', 'siret' => '00000000000000'] + $data)
            ->assertRedirectToRoute('pro.einvoices.partner.index');
        $new = User::whereEmail(self::EMAIL)->sole();
        $this->assertAuthenticatedAs($new);
        $this->assertTrue($new->isAutoEntrepreneur() && $new->hasAcceptedCurrentProTerms());
        $this->assertFalse($new->isAdmin() || $new->isServiceProvider() || $new->profile_public || $new->identity_verified);
        $this->assertNull($new->tva_number);
        $this->assertSame(self::SIRET, $new->siret);
        $this->assertNull($this->space->fresh()->code_hash);
        $this->assertSame([(string) $new->id], PartnerAccess::pilotIds());
        $this->assertTrue(PartnerAccess::enabled($new) && PartnerAccess::verificationOnly($new));
        $this->assertFalse(PartnerAccess::enabled($this->admin));
        $this->assertSame($before, $this->admin->fresh()->getRawOriginal());
        $this->assertDatabaseCount('super_pdp_connections', 0);
        $this->assertDatabaseCount('document_trials', 0);
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Espace indépendant')
            ->assertSee('732829320')->assertDontSee('name="reception"', false);
        auth()->logout();
        $this->post($url, $data)->assertSessionHasErrors('code');
        $this->assertDatabaseCount('users', 2);
    }

    public function test_wrong_space_missing_terms_invalid_regime_stale_or_reassigned_invitations_fail_closed(): void
    {
        $data = $this->invitation();
        $url = route('auth.pilot.activate', $this->space->id);
        $this->post(route('auth.pilot.activate', Str::uuid()->toString()), $data)->assertSessionHasErrors('code');
        $this->post($url, ['pro_terms' => false] + $data)->assertSessionHasErrors('pro_terms')->assertSessionMissing('_old_input.code');
        $this->post($url, ['status' => 'company'] + $data)->assertSessionHasErrors('status');
        $this->post($url, ['code' => '00000000'] + $data)->assertSessionHasErrors('code');
        $this->assertSame(1, $this->space->fresh()->failures);
        $this->artisan(self::COMMAND, ['siret' => self::SIRET, '--invite' => 'elsewhere@example.test', '--resend' => true])->assertFailed();
        $this->travel(25)->hours();
        $this->post($url, $data)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_controlled_private_workspace_requires_owner_consent_then_independent_grant_and_withdrawal_closes_both(): void
    {
        $data = $this->invitation();
        $this->post(route('auth.pilot.activate', $this->space->id), $data)->assertRedirectToRoute('pro.einvoices.partner.index');
        $user = User::whereEmail(self::EMAIL)->sole();
        $link = Link::create(['user_id' => $user->id, 'client_id' => 'app-testing', 'siren' => '732829320',
            'verified_siren' => '732829320', 'identity_status' => 'verified', 'company_status' => 'verified',
            'tokens' => ['access' => 'fake'], 'company_id' => 17, 'company_name' => 'Workspace']);
        config(['einvoicing.controlled' => true, 'einvoicing.partner.send' => true, 'einvoicing.partner.receive' => true]);
        $this->assertFalse(PartnerAccess::ready($user, $link));
        $route = route('pro.einvoices.partner.consent');
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Demander la production contrôlée');
        $this->post($route, ['connection' => $link->id + 1, 'confirm' => 'on', 'choice' => 'request'])->assertSessionHas('error');
        $this->post($route, ['connection' => $link->id, 'confirm' => 'on', 'choice' => 'request'])->assertSessionHas('success');
        $this->assertTrue(PartnerAccess::ready($user, $link->refresh()));
        $grants = app(\App\Services\EInvoicing\PartnerGrants::class);
        $this->assertFalse($grants::allows($user, $link, 'send'));
        $this->assertFalse($grants::available($user, $link, 'receive'));
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        foreach (['draft','activate'] as $action) {
            $grants->decide($admin, $user, ['action' => $action, 'siren' => $link->siren, 'connection' => $link->id,
                'confirm' => 1, 'directions' => ['send'], 'previous' => $grants::latest($link)?->id ?? 0]);
        }
        $this->assertTrue($grants::allows($user, $link, 'send'));
        $this->post($route, ['connection' => $link->id, 'confirm' => 'on', 'choice' => 'stop'])->assertSessionHas('success');
        $this->assertFalse($grants::allows($user, $link->refresh(), 'send'));
        $this->assertTrue(PartnerAccess::verificationOnly($user));
        $this->assertDatabaseCount('einvoice_approvals', 0);
    }

    public function test_two_separate_verified_companies_with_no_real_exchanges_even_if_flags_are_enabled(): void
    {
        $data = $this->invitation();
        $primary = User::factory()->create(['account_type' => 'professionnel', 'siret' => PublisherWorkspace::registeredSiret(),
            'is_active' => true, 'email_verified_at' => now()]);
        PublisherWorkspace::forceCreate(PublisherWorkspace::identity() + [
            'user_id' => $primary->id, 'activated_at' => now(), 'invited_email' => $primary->email,
        ]);
        $siren = PartnerAccess::siren($primary);
        $primaryLink = Link::create(['user_id' => $primary->id, 'client_id' => 'app-testing', 'siren' => $siren,
            'verified_siren' => $siren, 'identity_status' => 'verified', 'company_status' => 'verified',
            'tokens' => ['access' => 'primary-only'], 'company_id' => 17, 'company_name' => 'Primary only']);
        $before = $primaryLink->fresh()->getRawOriginal();
        $this->post(route('auth.pilot.activate', $this->space->id), $data)->assertRedirectToRoute('pro.einvoices.partner.index');
        $user = User::whereEmail(self::EMAIL)->sole();
        $this->assertTrue($user->isIndividualBusiness());
        $this->assertEqualsCanonicalizing([(string) $primary->id, (string) $user->id], PartnerAccess::pilotIds());
        config(['einvoicing.partner.pilot_ids' => ['publisher', $this->space->selection(), (string) $user->id],
            'einvoicing.partner.send' => true, 'einvoicing.partner.receive' => true, 'einvoicing.partner.reply' => true,
            'einvoicing.partner.report' => true, 'einvoicing.partner.auto_sync' => true]);
        $start = route('pro.einvoices.partner.start');
        $this->post($start, ['consent' => 'on', 'reception' => 1])->assertSessionHas('error');
        $location = $this->post($start, ['consent' => 'on'])->assertRedirect()->headers->get('location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('732829320', $params['superpdp_company_number']);
        $this->assertSame('send', $params['superpdp_send_and_receive']);
        $this->get(route('pro.einvoices.partner.callback', ['state' => $params['state'], 'code' => 'example']))
            ->assertSessionHas('success');
        $secondary = PartnerAccess::link($user);
        $this->assertTrue(PartnerAccess::verified($user, $secondary));
        $this->assertFalse(PartnerAccess::ready($user, $secondary));
        $this->assertFalse(PartnerAccess::verified($user, $primaryLink));
        $this->assertFalse(PartnerAccess::verified($primary, $secondary));
        $this->assertTrue(PartnerAccess::verified($primary, $primaryLink));
        $this->assertFalse(PartnerAccess::ready($primary, $primaryLink));
        $check = PilotCandidate::isolation($this->space->fresh());
        $this->assertTrue($check['isolated'] && $check['limited'] && $check['primary'] && $check['verified']);
        $this->post(route('pro.einvoices.partner.automatic'), ['active' => true])->assertForbidden();
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertDontSee('Primary only')->assertSee('Envoi réel fermé');
        $this->assertSame($before, $primaryLink->fresh()->getRawOriginal());
        $this->assertDatabaseCount('electronic_documents', 0);
        $this->assertDatabaseCount('super_pdp_connections', 2);
        Http::assertSentCount(6);
        config(['einvoicing.partner.pilot_ids' => [(string) $user->id]]);
        $this->assertFalse(PartnerAccess::enabled($user));
        config(['einvoicing.partner.pilot_ids' => [$this->space->selection()]]);
        $user->siret = $primary->siret;
        $this->assertFalse(PartnerAccess::enabled($user));
    }
}
