<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerAlerts;
use App\Services\EInvoicing\PartnerCommerce;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerMeter;
use App\Services\EInvoicing\PartnerOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PartnerCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private string $siren = '999999998';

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

    public function test_rollout_includes_existing_formulas_once_without_opening_any_business(): void
    {
        config(['einvoicing.controlled' => true]);
        $this->assertTrue(PartnerCommerce::includeCurrentPlans());
        $this->assertFalse(PartnerCommerce::includeCurrentPlans());
        $plans = PartnerCommerce::rules()['plans'];
        $this->assertSame(['monthly', 'pass_3m', 'pass_6m'], array_keys($plans));
        $this->assertFalse(PartnerCommerce::access($this->owner)['included']);
        ApprovedPilot::subscriber($this->owner);
        $this->assertTrue(PartnerCommerce::access($this->owner)['included']);
        PartnerCommerce::save($this->admin, $this->policy([]));
        $this->assertFalse(PartnerCommerce::includeCurrentPlans());
        $this->assertFalse(PartnerCommerce::access($this->owner)['included']);
        $this->assertDatabaseCount('einvoice_grants', 0);
        Http::assertNothingSent();
    }

    private function policy(array $eligible = [], int $volume = 50): array
    {
        $current = PartnerCommerce::rules();
        $plans = [];
        foreach (PartnerCommerce::offers($current) as $key => $offer) {
            $plans[$key] = ['volume' => $volume, 'included' => (int) in_array($key, $eligible, true)];
        }

        return ['budget' => '5.10', 'plans' => $plans, 'previous' => $current['id'], 'confirm' => 'on'];
    }

    private function event(string $scope, string $direction, ?int $remote, string $token, string $code): void
    {
        $doc = ElectronicDocument::create(['user_id' => $this->owner->id, 'scope' => $scope,
            'slot' => (string) Str::uuid(), 'direction' => $direction, 'remote_id' => $remote,
            'reference' => (string) Str::uuid(), 'format' => 'PDF', 'state' => 'report', 'circuit' => 'consumer',
            'digest' => str_repeat('a', 64), 'metadata' => [], 'original' => 'FAKE ONLY']);
        $doc->events()->create(['token' => $token, 'code' => $code, 'proof' => []]);
    }

    public function test_meter_excludes_local_imports_statuses_and_sandbox_and_preserves_a_single_check_across_reconnections(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 31)->setTime(21, 59));
        $link = $this->connection();
        $link->update(['checked_at' => now()->addSeconds(1)]);
        $this->event('member', 'in', null, 'original', 'incoming');
        $this->event('sandbox:12', 'in', 88, 'original', 'incoming');
        $this->event('member', 'in', 12, 'original', 'incoming');
        $this->event('member', 'out', 13, 'result-submit', 'api:uploaded');
        $this->event('member', 'out', 14, 'status-5-sale', 'report-sent');
        $this->event('member', 'out', null, 'result-sale', 'report-pending');
        $this->event('member', 'out', null, 'result-payment-1', 'report-sent');
        $this->travel(2)->minutes();
        $link->delete();
        $this->connection();
        $this->event('member', 'out', null, 'result-sale', 'report-sent');
        $march = PartnerMeter::month('2026-03');
        $this->assertSame(2, $march['documents']);
        $this->assertSame(3, $march['units']);
        $this->assertSame(2.03, $march['cost']);
        $this->assertSame(0.01, PartnerMeter::month('2026-04')['cost']);
        $this->assertDatabaseCount('einvoice_first_checks', 1);
        Http::assertNothingSent();
    }

    public function test_statement_replaces_estimate_and_repeated_checks_budget_and_mismatch_are_grouped_privately(): void
    {
        $link = $this->connection();
        $month = now('Europe/Paris')->format('Y-m');
        $this->actingAs($this->admin)->get(route('admin.einvoices'))->assertOk()
            ->assertSee('Estimation locale')->assertSee('2,00 €')->assertDontSee('never-display');
        DB::table('einvoice_usage')->insert(['month' => $month, 'company_id' => 71, 'siren' => $this->siren,
            'kyb_count' => 5, 'invoice_count' => 5, 'imported_at' => now()]);
        $meter = PartnerMeter::month($month);
        $this->assertSame(10.05, $meter['cost']);
        $this->assertCount(3, PartnerAlerts::review(1000));
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Vérifications répétées')
            ->assertSee('Seuil de dépenses atteint')->assertSee('Écart avec le relevé')->assertSee('10,05 €');
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(1, $this->admin->notifications()->count());
        $notification = $this->admin->notifications()->first()->data;
        $this->assertStringEndsWith('#cost-alerts', $notification['action_url']);
        $this->assertStringNotContainsString($this->siren, json_encode($notification));
        $this->assertSame(0, $this->owner->notifications()->count());
        DB::table('einvoice_usage')->update(['kyb_count' => 1, 'invoice_count' => 0]);
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame([], PartnerAlerts::review(1000));
        $link->update(['identity_status' => 'failed']);
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(2, $this->admin->notifications()->count());
        Http::assertNothingSent();
    }

    public function test_an_expired_or_failed_onboarding_is_flagged_but_pending_review_is_not(): void
    {
        $this->connection()->update(['identity_status' => 'needs_review']);
        PartnerOnboarding::save($this->owner, 'started');
        $this->assertEmpty(PartnerAlerts::review(1000));
        $this->travel(16)->minutes();
        $this->assertSame('Lien expiré', array_values(PartnerAlerts::review(1000))[0]['title']);
        PartnerOnboarding::save($this->owner, 'check_failed');
        $this->assertEmpty(PartnerAlerts::review(1000));
        $this->travel(3)->minutes();
        $this->assertSame('Dernier contrôle interrompu', array_values(PartnerAlerts::review(1000))[0]['title']);
        PartnerOnboarding::save($this->owner, 'linked');
        $this->assertEmpty(PartnerAlerts::review(1000));
        Http::assertNothingSent();
    }

    public function test_equal_totals_do_not_hide_charges_assigned_to_the_wrong_company(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $this->connection();
        $this->event('member', 'in', 88, 'original', 'incoming');
        foreach ([[71, $this->siren, 1, 0], [72, '732829320', 0, 1]] as [$id, $siren, $checks, $units]) {
            DB::table('einvoice_usage')->insert(['month' => '2026-11', 'company_id' => $id,
                'siren' => $siren, 'kyb_count' => $checks, 'invoice_count' => $units, 'imported_at' => now()]);
        }
        $this->assertSame(0.0, PartnerMeter::month('2026-11')['difference']);
        $this->assertArrayHasKey('allocation-2026-11-71', PartnerAlerts::review(1000));
        $this->travelTo(now()->setDate(2026, 12, 12));
        DB::table('einvoice_usage')->insert(['month' => '2026-12', 'company_id' => 71,
            'siren' => $this->siren, 'kyb_count' => 1, 'invoice_count' => 0, 'imported_at' => now()]);
        $this->assertArrayHasKey('checks-2026-12-71', PartnerAlerts::review(1000));
        Http::assertNothingSent();
    }

    public function test_previous_month_missing_and_spike_are_detected_only_with_activity(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 21));
        $this->assertEmpty(PartnerAlerts::review(1000));
        $this->connection();
        $this->travelTo(now()->setDate(2026, 2, 6));
        $this->assertArrayHasKey('missing-2026-01', PartnerAlerts::review(1000));
        DB::table('einvoice_usage')->insert(['month' => '2026-02', 'company_id' => 71, 'siren' => $this->siren,
            'kyb_count' => 2, 'invoice_count' => 0, 'imported_at' => now()]);
        $this->assertArrayHasKey('rise-2026-02', PartnerAlerts::review(1000));
        Http::assertNothingSent();
    }

    public function test_only_principal_can_save_rules_no_stale_write_no_grant_and_no_price_change(): void
    {
        $link = $this->connection();
        $url = route('admin.einvoices.commerce');
        $input = $this->policy(['monthly'], 9999);
        $this->actingAs(User::factory()->delegatedAdmin()->create())->post($url, $input)->assertForbidden();
        $this->actingAs($this->admin)->post($url, ['budget' => 0] + $input)->assertSessionHasErrors('budget');
        $this->post($url, ['confirm' => 0] + $input)->assertSessionHasErrors('confirm');
        $this->post($url, $input)->assertSessionHas('success');
        $this->post($url, $input)->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_commercial_rules', 1);
        $this->assertSame(510, PartnerCommerce::rules()['budget']);
        $offers = PartnerCommerce::offers(PartnerCommerce::rules());
        $this->assertLessThan(0, $offers['monthly']['balance']);
        $this->assertEquals(9.99, $offers['monthly']['plan']['amount']);
        $this->assertFalse(PartnerCommerce::access($this->owner)['included']);
        ApprovedPilot::subscriber($this->owner);
        $this->assertTrue(PartnerCommerce::access($this->owner)['included']);
        foreach (['send', 'receive', 'automatic', 'report', 'reply', 'sync'] as $operation) {
            $this->assertFalse(PartnerGrants::allows($this->owner, $link, $operation));
        }
        $this->actingAs($this->owner)->get(route('pro.einvoices.partner.index'))->assertOk()
            ->assertSee('Vérification seule')->assertDontSee('Seuil de dépenses')->assertDontSee('Marge estimée');
        $this->assertDatabaseCount('einvoice_grants', 0);
        Http::assertNothingSent();
    }

    public function test_individual_monthly_thresholds_are_advisory_scoped_and_exclude_simulated_invoices(): void
    {
        $link = $this->connection();
        config(['einvoicing.partner.pilot_ids' => [(string) $this->owner->id]]);
        $data = $this->policy(['monthly']);
        $data['plans']['monthly']['threshold'] = 5;
        PartnerCommerce::save($this->admin, $data);
        ApprovedPilot::subscriber($this->owner);
        $this->event('demo', 'out', 15, 'result-submit', 'fr:200');
        $this->event('member', 'in', null, 'original', 'incoming');
        foreach (range(1, 4) as $id) {
            $this->event('member', 'in', $id, 'original', 'incoming');
        }
        $this->actingAs($this->owner)->get(route('pro.einvoices.index'))->assertOk()
            ->assertSee('4 factures échangées')->assertSee('Vous approchez du seuil')->assertDontSee('Marge estimée');
        $this->assertSame(0, \App\Services\EInvoicing\PartnerVolume::personal($this->admin)['count']);
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->event('member', 'out', 17, 'result-submit', 'fr:200');
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(2, $this->owner->notifications()->count());
        $this->get(route('pro.einvoices.partner.index'))->assertSee('Seuil atteint');
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->assertDatabaseCount('einvoice_grants', 0);
        $this->assertDatabaseCount('pro_subscriptions', 1);
        $this->travel(32)->days();
        $this->assertSame(0, \App\Services\EInvoicing\PartnerVolume::personal($this->owner)['count']);
        Http::assertNothingSent();
    }

    public function test_prepaid_grace_expiry_and_trial_are_separate_from_verification(): void
    {
        PartnerCommerce::save($this->admin, $this->policy(['pass_3m']));
        $this->connection();
        DB::table('document_trials')->insert(['user_id' => $this->owner->id, 'started_at' => now()]);
        $pass = $this->owner->proSubscriptions()->create(['plan' => 'pass_3m', 'amount' => 27,
            'status' => 'active', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addMonths(3)]);
        $this->assertFalse(PartnerCommerce::access($this->owner)['included']);
        $this->travel(3)->days();
        $this->assertTrue(PartnerCommerce::access($this->owner)['included']);
        $pass->update(['payment_failed_at' => now(), 'grace_ends_at' => now()->addDay()]);
        $this->assertTrue(PartnerCommerce::access($this->owner)['grace']);
        $this->travel(2)->days();
        $this->assertFalse(PartnerCommerce::access($this->owner)['included']);
        Http::assertNothingSent();
    }

    public function test_a_grant_cannot_survive_removing_and_restoring_a_plan_or_a_replacement_subscription(): void
    {
        $link = $this->connection();
        config(['einvoicing.partner.pilot_ids' => [(string) $this->owner->id], 'einvoicing.partner.send' => true]);
        ApprovedPilot::seed($link);
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'send'));
        PartnerCommerce::save($this->admin, $this->policy(['monthly'], 80));
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'send'));
        PartnerCommerce::save($this->admin, $this->policy());
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        PartnerCommerce::save($this->admin, $this->policy(['monthly']));
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        ApprovedPilot::seed($link);
        $this->assertTrue(PartnerGrants::allows($this->owner, $link, 'send'));
        $this->owner->proSubscriptions()->update(['status' => 'expired']);
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        ApprovedPilot::subscriber($this->owner);
        $this->assertFalse(PartnerGrants::allows($this->owner, $link, 'send'));
        Http::assertNothingSent();
    }
}
