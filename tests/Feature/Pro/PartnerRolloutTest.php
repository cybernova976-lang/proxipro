<?php

namespace Tests\Feature\Pro;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerOnboarding;
use App\Services\EInvoicing\PartnerUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

final class PartnerRolloutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private string $siren = '999999998';

    private const CSV = "company_id,company_number,formal_name,invoice_count,kyb_count\r\n71,999999998,\"Nom, confidentiel\",3,1\r\n72,732829320,Second,0,1\r\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->completeForVerification()->create([
            'account_type' => 'professionnel', 'siret' => Example::invoice('sale')->seller_snapshot['siret'],
            'company_name' => 'Studio du Parc', 'identity_verified' => true, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->admin = User::factory()->principalAdmin()->create();
        config(['einvoicing.partner' => ['client_id' => 'pilot-local', 'secret' => 'fake-test',
            'pilot_ids' => ['verify:'.$this->owner->id], 'send' => false, 'receive' => false,
            'reply' => false, 'report' => false, 'auto_sync' => false]]);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function connection(bool $receive = true): Link
    {
        return Link::create(['user_id' => $this->owner->id, 'client_id' => 'pilot-local', 'company_id' => 71,
            'siren' => $this->siren, 'verified_siren' => $this->siren, 'expires_at' => now()->addHour(),
            'company_status' => 'verified', 'identity_status' => 'verified', 'addresses' => [],
            'request_reception' => $receive, 'tokens' => ['access' => 'never-display'], 'checked_at' => now()]);
    }

    private function futureConfiguration(): void
    {
        ApprovedPilot::subscriber($this->owner);
        config(['einvoicing.partner.pilot_ids' => [(string) $this->owner->id]]);
        foreach (['send', 'receive', 'report', 'reply', 'auto_sync'] as $flag) {
            config(['einvoicing.partner.'.$flag => true]);
        }
    }

    private function decision(Link $link, string $action, array $directions = ['send']): array
    {
        return ['connection' => $link->id, 'siren' => $this->siren, 'action' => $action, 'directions' => $directions,
            'confirm' => 'on', 'previous' => PartnerGrants::latest($link)?->id ?? 0];
    }

    public function test_applications_never_expand_server_selection_and_can_be_withdrawn(): void
    {
        config(['einvoicing.partner.pilot_ids' => []]);
        $home = route('pro.einvoices.partner.index');
        $url = route('pro.einvoices.partner.application');
        $this->actingAs($this->owner)->get($home)->assertOk()->assertSee('Demander un accès pilote');
        $this->post($url, ['choice' => 'apply'])->assertSessionHas('success');
        $this->post($url, ['choice' => 'apply'])->assertSessionHas('success');
        $this->assertDatabaseCount('einvoice_onboardings', 1);
        $this->get($home)->assertSee('Demande reçue')->assertDontSee('Continuer sur SUPER PDP');
        $this->post(route('pro.einvoices.partner.start'), ['consent' => 'on'])->assertSessionHas('error');
        $this->assertSame([], PartnerAccess::pilotIds());
        $this->actingAs($this->admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Candidatures au pilote')->assertSee('Studio du Parc');
        $this->actingAs($this->owner)->post($url, ['choice' => 'withdraw'])->assertSessionHas('success');
        $this->assertDatabaseCount('einvoice_onboardings', 0);
        Http::assertNothingSent();
    }

    public function test_registration_prefers_a_business_profile_and_siret_update_resumes_the_journey(): void
    {
        $this->get(route('register', ['continue' => 'e-invoicing', 'from_tool' => 'e-invoicing']))
            ->assertOk()->assertSee('id="account_type" value="professionnel"', false);
        $siret = $this->owner->siret;
        $this->owner->forceFill(['siret' => null])->save();
        $home = route('pro.einvoices.partner.index');
        $this->actingAs($this->owner)->get($home)->assertOk()->assertSee('from=einvoice');
        $this->get(route('pro.account-status', ['from' => 'einvoice']))->assertOk()->assertSee('name="return_to"', false);
        $this->put(route('pro.account-status.update'), ['pro_status' => 'entreprise', 'siret' => $siret, 'return_to' => 'einvoice'])
            ->assertRedirect($home);
        $this->assertSame($siret, $this->owner->fresh()->siret);
        Http::assertNothingSent();
    }

    public function test_assisted_admission_is_scoped_versioned_and_never_grants_live_exchanges(): void
    {
        config(['einvoicing.partner.pilot_ids' => []]);
        $this->get(route('tools.e-invoicing'))->assertOk()->assertSee('Participer au pilote')->assertSee('continue=e-invoicing');
        $apply = route('pro.einvoices.partner.application');
        $home = route('pro.einvoices.partner.index');
        $decision = route('admin.einvoices.admission', $this->owner);
        $this->actingAs($this->owner)->post($apply, ['choice' => 'apply', 'goal' => 'both', 'assistance' => 1])->assertSessionHas('success');
        $this->assertSame(1, $this->admin->notifications()->where('type', \App\Notifications\EInvoicePilotAlert::class)->count());
        $this->get($home)->assertOk()->assertSee('Accompagnement demandé')->assertSee('Envoyer et recevoir');
        $data = ['previous' => PartnerOnboarding::current($this->owner)->application_ref, 'confirm' => 'on',
            'action' => 'select', 'siret' => $this->owner->siret];
        $this->post($decision, $data)->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Sélectionner en vérification seule');
        $this->post($decision, ['siret' => '99999998000001'] + $data)->assertSessionHas('error');
        $this->post($decision, $data)->assertSessionHas('success');
        $this->post($decision, $data)->assertSessionHas('error');
        $this->assertTrue(PartnerAccess::enabled($this->owner));
        $this->assertTrue(PartnerAccess::verificationOnly($this->owner));
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->actingAs($this->owner)->get($home)->assertSee('Votre candidature est retenue')->assertSee('Envoi réel fermé');
        $link = $this->connection(false);
        $this->actingAs($this->admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Préparer sans ouvrir');
        $version = fn () => DB::table('einvoice_admissions')->value('version');
        $next = ['action' => 'prepare', 'connection' => $link->id, 'previous' => $version()] + $data;
        $this->post($decision, $next)->assertSessionHas('success');
        $this->assertFalse(PartnerAccess::verificationOnly($this->owner));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'receive'));
        $this->post($decision, $next)->assertSessionHas('error');
        $this->post($decision, ['previous' => $version(), 'action' => 'restrict'] + $next)->assertSessionHas('success');
        $this->assertTrue(PartnerAccess::verificationOnly($this->owner));
        $this->assertDatabaseCount('einvoice_admission_events', 3);
        $this->assertDatabaseCount('einvoice_grants', 0);
        $this->owner->forceFill(['siret' => '73282932000074'])->save();
        $this->assertFalse(PartnerAccess::enabled($this->owner));
        Http::assertNothingSent();
    }

    public function test_another_account_cannot_claim_the_same_company_or_reuse_a_connection_grant(): void
    {
        config(['einvoicing.partner.pilot_ids' => []]);
        $this->actingAs($this->admin);
        $other = User::factory()->completeForVerification()->create(['account_type' => 'professionnel',
            'siret' => $this->owner->siret, 'email_verified_at' => now(), 'is_active' => true]);
        foreach ([$this->owner, $other] as $user) {
            PartnerOnboarding::apply($user, false);
            $this->post(route('admin.einvoices.admission', $user), [
                'action' => 'select', 'previous' => PartnerOnboarding::current($user)->application_ref,
                'confirm' => 'on', 'siret' => $user->siret,
            ])->assertSessionHas($user->is($other) ? 'error' : 'success');
        }
        $this->assertFalse(PartnerAccess::enabled($other));
        $link = $this->connection(false);
        $this->post(route('admin.einvoices.admission', $this->owner), [
            'action' => 'prepare', 'connection' => $link->id, 'previous' => DB::table('einvoice_admissions')->value('version'),
            'confirm' => 'on', 'siret' => $this->owner->siret,
        ])->assertSessionHas('success');
        $link->delete();
        $this->assertFalse(PartnerAccess::canRequestReception($this->owner));
        config(['einvoicing.partner.receive' => true]);
        $this->assertTrue(PartnerAccess::canRequestReception($this->owner));
        $new = $this->connection();
        $this->assertTrue(PartnerAccess::verificationOnly($this->owner));
        $this->assertFalse(PartnerGrants::allows($this->owner, $new, 'receive'));
        Http::assertNothingSent();
    }

    public function test_withdrawal_and_new_application_invalidate_an_old_admin_form(): void
    {
        config(['einvoicing.partner.pilot_ids' => []]);
        $url = route('admin.einvoices.admission', $this->owner);
        PartnerOnboarding::apply($this->owner, false);
        $data = ['action' => 'select', 'siret' => $this->owner->siret, 'confirm' => 'on',
            'previous' => PartnerOnboarding::current($this->owner)->application_ref];
        PartnerOnboarding::apply($this->owner, true);
        PartnerOnboarding::apply($this->owner, false);
        $this->actingAs($this->admin)->post($url, $data)->assertSessionHas('error');
        $this->post($url, ['action' => 'decline', 'previous' => PartnerOnboarding::current($this->owner)->application_ref] + $data)->assertSessionHas('success');
        $this->assertSame([], PartnerAccess::pilotIds());
        $this->actingAs($this->owner)->get(route('pro.einvoices.partner.index'))->assertSee('Votre candidature n’a pas été retenue');
        Http::assertNothingSent();
    }

    public function test_return_is_resumable_without_a_duplicate_or_a_provider_call(): void
    {
        $home = route('pro.einvoices.partner.index');
        $url = route('pro.einvoices.partner.start');
        $data = ['consent' => 'on'];
        $this->actingAs($this->owner);
        $first = $this->post($url, $data)->headers->get('location');
        parse_str(parse_url($first, PHP_URL_QUERY), $params);
        $attempt = PartnerOnboarding::current($this->owner)->attempt;
        $this->get($home)->assertSee('Reprendre la connexion')->assertSee('retour de SUPER PDP')->assertDontSee($params['state']);
        $this->post($url, $data)->assertSessionHas('error');
        $this->assertSame($attempt, PartnerOnboarding::current($this->owner)->attempt);
        $this->travel(16)->minutes();
        $this->get($home)->assertSee('Le lien de retour a expiré');
        $next = $this->post($url, $data + ['restart' => '1'])->headers->get('location');
        parse_str(parse_url($next, PHP_URL_QUERY), $fresh);
        $this->assertNotSame($params['state'], $fresh['state']);
        $this->assertFalse(PartnerOnboarding::consume($this->owner, $attempt, 'interrupted'));
        $this->get(route('pro.einvoices.partner.callback', ['state' => $params['state'], 'code' => 'stale']))
            ->assertSessionHas('error');
        $this->assertSame('started', PartnerOnboarding::current($this->owner)->stage);
        $this->get(route('pro.einvoices.partner.callback', ['state' => $fresh['state'], 'error' => 'access_denied']))
            ->assertSessionHas('error');
        $this->get($home)->assertSee('L’autorisation n’a pas abouti');
        $this->assertNull(PartnerOnboarding::current($this->owner)->attempt);
        $this->owner->update(['siret' => '73282932000074']);
        $this->get($home)->assertDontSee('Reprendre la connexion');
        Http::assertNothingSent();
    }

    public function test_completed_verification_without_an_address_is_not_an_error_or_authority_to_exchange(): void
    {
        $link = $this->connection(false);
        $this->actingAs($this->owner)->get(route('pro.einvoices.partner.index'))->assertOk()
            ->assertSee('Vérification terminée')->assertSee('Aucune démarche supplémentaire')
            ->assertDontSee('adresse à confirmer')->assertSee('Envoi réel fermé');
        $url = route('admin.einvoices.grants', $this->owner);
        $draft = $this->decision($link, 'draft');
        $this->actingAs(User::factory()->delegatedAdmin()->create())->post($url, $draft)->assertForbidden();
        $this->actingAs($this->admin)->post($url, $draft)->assertSessionHas('success');
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Plan en attente de confirmation')
            ->assertDontSee('Confirmer l’ouverture réelle')->assertDontSee('never-display');
        $this->post($url, $this->decision($link, 'activate'))->assertSessionHas('error');
        $this->futureConfiguration();
        config(['einvoicing.partner.pilot_ids' => ['verify:'.$this->owner->id, (string) $this->owner->id]]);
        $this->post($url, $this->decision($link, 'activate'))->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_grants', 1);
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        Http::assertNothingSent();
    }

    public function test_opening_with_direct_dispatch_requires_cost_confirmation_and_creates_scoped_rights(): void
    {
        $this->futureConfiguration();
        config(['einvoicing.controlled' => true]);
        $link = $this->connection(false);
        $url = route('admin.einvoices.grants', $this->owner);
        $this->actingAs($this->admin)->post($url, $this->decision($link, 'draft'))->assertSessionHas('success');
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Envoi direct après confirmation');
        $options = $this->decision($link, 'activate') + [
            'dispatch' => 'direct', 'daily_limit' => 2, 'monthly_limit' => 10, 'allow_reports' => 1, 'allow_sync' => 1,
        ];
        $this->post($url, $options)->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_trust_events', 0);
        $this->post($url, $options + ['consent_costs' => 1])->assertSessionHas('success');
        $grant = PartnerGrants::latest($link);
        $this->assertDatabaseHas('einvoice_trust_events', ['grant_id' => $grant->id, 'trusted' => true, 'daily_limit' => 2]);
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'automatic'));
        $this->assertFalse($link->fresh()->auto_sync);
        $this->assertTrue(\App\Services\EInvoicing\RecurringExchange::reporting($this->owner, $link));
        $this->post($url, $this->decision($link, 'close'))->assertSessionHas('success');
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'automatic'));
        Http::assertNothingSent();
    }

    public function test_plan_requires_fresh_separate_confirmation_and_pause_erases_the_grant(): void
    {
        $link = $this->connection();
        $this->futureConfiguration();
        $url = route('admin.einvoices.grants', $this->owner);
        $this->actingAs($this->owner)->post(route('pro.einvoices.partner.sync'))->assertSessionHas('error');
        $this->actingAs($this->admin)->post($url, $this->decision($link, 'activate'))->assertSessionHas('error');
        $draft = $this->decision($link, 'draft');
        $this->post($url, ['confirm' => 'no'] + $draft)->assertSessionHasErrors('confirm');
        $this->post($url, ['siren' => '732829320'] + $draft)->assertSessionHas('error');
        $this->post($url, $draft)->assertSessionHas('success');
        $this->post($url, $draft)->assertSessionHas('error');
        $this->post($url, $this->decision($link, 'activate', ['receive']))->assertSessionHas('error');
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->post($url, $this->decision($link, 'activate'))->assertSessionHas('success');
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'report'));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'receive'));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'reply'));
        config(['einvoicing.partner.send' => false]);
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        $link->update(['auto_sync' => true]);
        $pause = route('admin.einvoices.pilot', $this->owner);
        app(PartnerAccess::class)->exclusive($this->owner, function () use ($pause) {
            $this->post($pause, ['confirm' => 1, 'decision' => 'pause', 'previous' => 0])->assertSessionHas('success');
        });
        $this->post($pause, ['confirm' => 1, 'decision' => 'resume', 'previous' => DB::table('einvoice_pilot_decisions')->value('id')])->assertSessionHas('success');
        config(['einvoicing.partner.send' => true]);
        $this->assertFalse($link->fresh()->auto_sync);
        $this->assertSame('close', PartnerGrants::latest($link)->action);
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        Http::assertNothingSent();
    }

    public function test_receipt_requires_consent_and_the_grant_is_not_reusable_on_reconnection(): void
    {
        $link = $this->connection(false);
        $this->futureConfiguration();
        $url = route('admin.einvoices.grants', $this->owner);
        $this->actingAs($this->admin)->post($url, $this->decision($link, 'draft', ['receive']))->assertSessionHas('success');
        $this->post($url, $this->decision($link, 'activate', ['receive']))->assertSessionHas('error');
        $link->update(['request_reception' => true]);
        $this->post($url, $this->decision($link, 'activate', ['receive']))->assertSessionHas('success');
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'receive'));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'report'));
        $link->delete();
        $this->assertFalse(PartnerGrants::allows($this->owner, $this->connection(), 'receive'));
        Http::assertNothingSent();
    }

    public function test_restatement_replaces_month_only_and_counts_only_matching_entities(): void
    {
        $this->connection();
        $month = now('Europe/Paris')->format('Y-m');
        $file = static fn ($text) => ['statement' => UploadedFile::fake()->createWithContent('price_breakdown.csv', $text),
            'month' => $month, 'confirm' => 1];
        $url = route('admin.einvoices.usage');
        $this->actingAs(User::factory()->delegatedAdmin()->create())->post($url, $file(self::CSV))->assertForbidden();
        $this->actingAs($this->admin)->post($url, $file(self::CSV))->assertSessionHas('success');
        $this->post($url, $file(self::CSV))->assertSessionHas('error');
        $this->post($url, $file(str_replace('71,999999998', '71,732829329', self::CSV)) + ['replace' => 1])->assertSessionHas('error');
        $this->post($url, $file(self::CSV."71,999999998,duplicate,1,1\n") + ['replace' => 1])->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_usage', 2);
        $this->get(route('admin.einvoices', ['month' => $month, 'search' => '999 999']))->assertOk()
            ->assertSee('4,03 €')->assertSee('2,03 €')->assertSee('Studio du Parc')->assertDontSee('Nom, confidentiel');
        $this->travel(61)->seconds();
        $this->post($url, $file(str_replace(',3,1', ',5,2', self::CSV)) + ['replace' => 1])->assertSessionHas('success');
        $this->assertDatabaseCount('einvoice_usage', 2);
        $this->get(route('admin.einvoices'))->assertSee('Vérifications multiples à contrôler')->assertSee('4,05 €');
        Http::assertNothingSent();
    }

    public function test_zip_reads_only_aggregate_data_and_excludes_all_names(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdp');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('price_breakdown.csv', self::CSV);
            $zip->addFromString('invoice_usage.csv', 'NOT FOR IMPORT');
            $zip->close();
            $rows = PartnerUsage::read($path);
            $this->assertCount(2, $rows);
            $this->assertSame(['company_id', 'siren', 'invoice_count', 'kyb_count'], array_keys($rows[0]));
        } finally {
            unlink($path);
        }
    }
}
