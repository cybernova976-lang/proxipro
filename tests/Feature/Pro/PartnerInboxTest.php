<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Doc;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerApi;
use App\Services\EInvoicing\PilotHealth;
use App\Services\EInvoicing\PilotExchangeCheck;
use App\Services\EInvoicing\PilotRollout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PartnerInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Link $link;

    private array $ids = [101];

    private array $events = [];

    private array $embedded = [];

    private array $posts = [];

    private int $broken = 0;

    private int $company = 71;

    private bool $lost = false;

    private bool $routed = true;

    private string $xml = '<?xml version="1.0"?><Invoice/>';

    private string $buyer = '999999998';

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->completeForVerification()->create(['account_type' => 'professionnel', 'is_active' => true, 'siret' => Example::invoice('sale')->seller_snapshot['siret'], 'identity_verified' => true]);
        $this->actingAs($this->user);
        $this->link = Link::create(['user_id' => $this->user->id, 'client_id' => 'client-prod', 'company_id' => 71, 'siren' => $this->buyer, 'verified_siren' => $this->buyer, 'expires_at' => now()->addHour(),
            'company_status' => 'verified', 'identity_status' => 'verified', 'tokens' => ['access' => 'fake-token'], 'request_reception' => true]);
        config(['einvoicing.partner' => ['client_id' => 'client-prod', 'secret' => 'secret-test', 'pilot_ids' => [(string) $this->user->id], 'auto_sync' => true, 'receive' => true, 'reply' => true, 'send' => false]]);
        ApprovedPilot::seed($this->link, false);
        Http::preventStrayRequests();
        Http::fake([PartnerApi::HOST.'/*' => function (Request $request) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            if ($request->method() === 'POST') {
                $this->assertSame('invoice_events', $path);
                $this->posts[] = $request->data();

                return $this->lost ? Http::response([], 504) : Http::response(['id' => 99] + $request->data());
            }
            if (is_numeric($path)) {
                if (($request['format'] ?? null) === 'original') {
                    if ($this->broken == (int) $path) {
                        return Http::response('error', 503);
                    }

                    return $path === '102' ? Http::response('%PDF-1.7 data %%EOF', 200, ['Content-Type' => 'application/pdf'])
                     : Http::response($this->xml, 200, ['Content-Type' => 'application/xml']);
                }

                return Http::response(['id' => (int) $path, 'direction' => 'in', 'company_id' => $this->company, 'processing_rule' => 'B2B', 'events' => $this->embedded,
                    'en_invoice' => ['number' => 'A-'.$path, 'currency_code' => 'EUR', 'seller' => ['name' => 'Papeterie fictive'], 'buyer' => ['legal_registration_identifier' => ['value' => $this->buyer, 'scheme' => '0002']], 'totals' => ['total_with_vat' => '63.00']]]);
            }
            if ($path === 'invoices') {
                $list = collect($this->ids)->filter(fn ($id) => $id > (int) ($request['starting_after_id'] ?? 0))->values();

                return Http::response(['data' => $list->take(3)->map(fn ($id) => ['id' => $id, 'company_id' => 71, 'direction' => 'in']), 'has_after' => $list->count() > 3]);
            }

            return Http::response(match ($path) {
                'companies' => [],
                'directory_entries' => ['data' => [['company' => ['id' => 71], 'directory' => 'ppf', 'identifier' => $this->buyer, 'status' => 'created']]],
                'entries' => ['data' => [['company' => ['number' => $this->buyer], 'identifier' => '0225:'.$this->buyer, 'is_active' => $this->routed]]],
                'me' => str_contains($request->url(), 'companies/me') ? ['env' => 'production', 'id' => 71, 'number_scheme' => 'fr_siren', 'number' => '999999998', 'formal_name' => 'Ma société'] : ['client_id' => 'client-prod', 'company_verification_status' => 'verified', 'user_identity_verification_status' => 'verified'],
                'invoice_events' => ['data' => collect($this->events)->filter(fn ($e) => $e['id'] > (int) ($request['starting_after_id'] ?? 0))->values(), 'has_after' => false],
                default => throw new \LogicException($path)
            });
        }]);
    }

    private function url(string $action, mixed $id = []): string
    {
        return route('pro.einvoices.partner.'.$action, $id);
    }

    private function load(): Doc
    {
        $this->post($this->url('sync'))->assertSessionHas('success');

        return Doc::firstOrFail();
    }

    public function test_scheduled_collection_requires_both_consents_and_stops_before_exceeding_limit(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $grant = DB::table('einvoice_grants')->value('id');
        DB::table('einvoice_grants')->update(['scope_siret' => $this->user->siret, 'actor_id' => $admin->id,
            'allow_sync' => true, 'monthly_limit' => 2]);
        $this->ids = [101, 102, 103];
        $this->post($this->url('automatic'), ['active' => 1, 'grant' => $grant])->assertForbidden();
        $this->link->update(['addresses' => ['0225:999999998' => 'active']]);
        $this->get($this->url('index'))->assertOk()->assertSee('Activer la relève');
        $this->post($this->url('automatic'), ['active' => 1, 'grant' => $grant + 1])->assertForbidden();
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        Http::assertNothingSent();
        $this->post($this->url('automatic'), ['active' => 1, 'grant' => $grant])->assertSessionHas('success');
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        $this->assertSame(102, $this->link->fresh()->incoming_cursor);
        $this->assertTrue($this->link->fresh()->more);
        $this->post($this->url('sync'), ['scheduled' => 1, 'grant' => $grant])->assertSessionHas('success');
        $this->assertSame(2, Doc::count());
        $this->assertDatabaseCount('einvoice_auto_usage', 2);
        $this->assertDatabaseCount('einvoice_approvals', 0);
        $before = count(Http::recorded());
        $admin->forceFill(['is_active' => false])->save();
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        $this->assertCount($before, Http::recorded());
        $this->post($this->url('automatic'), ['active' => 0])->assertSessionHas('success');
        $this->assertNull($this->link->fresh()->auto_grant_id);
        $this->assertSame([], $this->posts);
    }

    public function test_scheduled_collection_stops_before_reading_originals_when_routing_disappears(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $grant = DB::table('einvoice_grants')->value('id');
        DB::table('einvoice_grants')->update(['scope_siret' => $this->user->siret, 'actor_id' => $admin->id,
            'allow_sync' => true, 'monthly_limit' => 2]);
        $this->link->update(['addresses' => ['0225:999999998' => 'active']]);
        $this->post($this->url('automatic'), ['active' => 1, 'grant' => $grant])->assertSessionHas('success');
        $this->routed = false;
        $this->artisan('einvoices:sync-partners')->assertFailed();
        $this->assertFalse($this->link->fresh()->auto_sync);
        $this->assertDatabaseCount('einvoice_auto_usage', 0);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/invoices') || str_contains($request->url(), '/invoice_events'));
    }

    public function test_controlled_sync_is_manual_and_consent_is_bound_to_the_actual_reply(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $this->assertFalse(\App\Services\EInvoicing\PartnerGrants::allows($this->user, $this->link, 'automatic'));
        $this->post($this->url('sync'));
        $this->assertSame(0, $this->link->fresh()->failures);
        Http::assertNothingSent();
        $authorize = function () use ($admin) {
            $item = DB::table('einvoice_approvals')->latest('id')->first();
            $this->actingAs($admin)->post(route('admin.einvoices.decide', $item->id), [
                'siren' => $item->siren, 'confirm' => 'on', 'decision' => 'approved', 'fingerprint' => $item->fingerprint,
            ])->assertSessionHas('success');
            $this->actingAs($this->user);
        };
        $authorize();
        $doc = $this->load();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/invoices?') && $r['limit'] == 1);
        $url = $this->url('reply', $doc);
        $this->post($url, ['decision' => 'approve', 'confirm' => 1]);
        $authorize();
        $this->post($url, ['decision' => 'refuse', 'confirm' => 1, 'reason' => array_key_first(\App\Services\EInvoicing\Exchange::REASONS)]);
        $this->assertCount(0, $this->posts);
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'reply', 'state' => 'pending']);
        $this->post($url, ['decision' => 'approve', 'confirm' => 1])->assertSessionHas('success');
        $this->assertCount(1, $this->posts);
    }

    public function test_incoming_original_is_encrypted_downloadable_and_separate_from_tests(): void
    {
        $doc = $this->load();
        $this->assertSame('member', $doc->scope);
        $this->assertSame($this->xml, $doc->bytes());
        $this->assertStringNotContainsString('Papeterie', DB::table('electronic_documents')->value('metadata'));
        $this->get(route('pro.einvoices.index', ['tab' => 'inbox']))->assertOk()->assertSee('Papeterie fictive')->assertDontSee('Recevoir une facture fictive');
        $this->get(route('pro.einvoices.index', ['tab' => 'demo']))->assertDontSee('Papeterie');
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Transmettre mon accord');
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertContent($this->xml);
        $this->load();
        $this->assertSame(1, $this->user->notifications()->count());
        $this->assertDatabaseCount('electronic_documents', 1);
        $this->actingAs(User::factory()->create());
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertNotFound();
        $this->post($this->url('reply', $doc))->assertNotFound();
    }

    public function test_real_exchange_review_excludes_manual_documents_and_detects_a_damaged_original(): void
    {
        $status = fn () => array_values(PilotExchangeCheck::progress($this->user, PilotExchangeCheck::last($this->link)));
        app(\App\Services\EInvoicing\Archive::class)->purchase($this->user, ['number' => 'Manual'], '%PDF-import');
        $this->post($this->url('proofs'))->assertSessionHas('success');
        $this->assertSame('Aucun original enregistré', $status()[1]);
        $this->assertFalse(PilotExchangeCheck::last($this->link)['received']);
        $this->assertEquals(0, PilotRollout::volume()['total']);
        $this->load();
        $doc = Doc::whereNotNull('remote_id')->sole();
        $this->assertSame('Contrôle à effectuer', $status()[1]);
        $this->post($this->url('proofs'))->assertSessionHas('success');
        $this->assertSame(['Aucun dépôt enregistré', 'Confirmé'], $status());
        $result = PilotExchangeCheck::last($this->link);
        $this->assertTrue($result['received']);
        $this->assertFalse($result['sent'] || $result['delivered'] || $result['failed']);
        $this->assertEquals(1, PilotRollout::volume()['received']);
        $this->get($this->url('index'))->assertOk()->assertSee('Original fournisseur et provenance vérifiés');
        $doc->update(['original' => base64_encode('corrupt')]);
        $this->post($this->url('proofs'))->assertSessionHas('error');
        $this->assertSame('À vérifier', $status()[1]);
        $this->assertTrue(PilotExchangeCheck::last($this->link)['failed']);
        $this->assertFalse(PilotExchangeCheck::last($this->link)['received']);
        $this->travel(25)->hours();
        $this->assertNull(PilotExchangeCheck::last($this->link));
        $this->assertSame('Contrôle à effectuer', $status()[1]);
    }

    public function test_an_identical_manual_pdf_becomes_one_payable_with_its_existing_classification(): void
    {
        $this->ids = [102];
        $manual = app(\App\Services\EInvoicing\Archive::class)->purchase($this->user, [
            'counterparty' => 'Papeterie fictive', 'number' => 'A-102', 'currency' => 'EUR', 'total' => '63.00',
            'expense' => ['category' => 'equipment', 'paid' => '2025-03-15'],
        ], '%PDF-1.7 data %%EOF');
        $this->post($this->url('sync'))->assertSessionHas('success');
        $this->assertSame('replaced', $manual->refresh()->state);
        $rows = \App\Services\EInvoicing\PurchaseLedger::rows($this->user, []);
        $this->assertCount(1, $rows);
        $this->assertSame('equipment', $rows->first()['category']);
        $this->assertSame('paid', $rows->first()['state']);
        $this->assertSame(1, \App\Services\EInvoicing\PilotEvidence::counts()['Originaux reçus dans Prokejem']);
    }

    public function test_muting_the_invoice_bell_does_not_hide_or_interrupt_the_inbox(): void
    {
        $this->user->forceFill(['muted_bell_categories' => ['quotes']])->save();
        $doc = $this->load();
        $this->assertSame(0, $this->user->notifications()->count());
        $this->get(route('pro.einvoices.index', ['tab' => 'inbox']))->assertOk()->assertSee('Papeterie fictive');
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertContent($this->xml);
        $this->assertSame(101, $this->link->refresh()->incoming_cursor);
    }

    public function test_existing_decision_in_detail_blocks_a_second_response_before_event_feed_catches_up(): void
    {
        $doc = $this->load();
        $this->embedded = [['id' => 45, 'invoice_id' => 101, 'status_code' => 'fr:205']];
        $this->post($this->url('reply', $doc), ['decision' => 'refuse', 'confirm' => 'on', 'reason' => 'DEST_ERR'])->assertSessionHas('error');
        $this->assertSame('fr:205', $doc->refresh()->state);
        $this->assertEmpty($this->posts);
    }

    public function test_refusal_needs_a_reason_and_cannot_be_submitted_twice(): void
    {
        $doc = $this->load();
        $payload = ['decision' => 'refuse', 'confirm' => 'on'];
        $this->post($this->url('reply', $doc), $payload)->assertSessionHasErrors('reason');
        $this->post($this->url('reply', $doc), $payload + ['reason' => 'DEST_ERR'])->assertSessionHas('success');
        $this->post($this->url('reply', $doc), $payload + ['reason' => 'DEST_ERR'])->assertSessionHas('error');
        $this->assertSame('fr:210', $doc->refresh()->state);
        $this->assertSame(1, \App\Services\EInvoicing\PilotEvidence::counts()['Refus avec retour 210']);
        $this->get(route('pro.einvoices.purchases', ['state' => 'review']))->assertOk()->assertSee('Papeterie fictive');
        $this->assertSame([['invoice_id' => 101, 'status_code' => 'fr:210', 'details' => [['reason' => 'DEST_ERR']]]], $this->posts);
    }

    public function test_provider_decision_prevents_late_approval(): void
    {
        $doc = $this->load();
        $this->events = [['invoice_id' => 101, 'id' => 24, 'status_code' => 'fr:210']];
        $this->post($this->url('reply', $doc), ['decision' => 'approve', 'confirm' => 1])->assertSessionHas('error');
        $this->assertSame('fr:210', $doc->refresh()->state);
        $this->assertEmpty($this->posts);
    }

    public function test_lost_reply_is_recovered_by_read_only_refresh_without_replay(): void
    {
        $doc = $this->load();
        $this->lost = true;
        $payload = ['decision' => 'approve', 'confirm' => 1];
        $this->post($this->url('reply', $doc), $payload)->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->refresh()->state);
        $this->post($this->url('reply', $doc), $payload)->assertSessionHas('error');
        $this->events = [['invoice_id' => 101, 'id' => 24, 'status_code' => 'fr:205']];
        $this->post($this->url('refresh', $doc))->assertSessionHas('success');
        $this->load();
        $this->assertSame(1, $doc->events()->where('remote_id', 24)->count());
        $this->assertSame('fr:205', $doc->refresh()->state);
        $this->assertCount(1, $this->posts);
    }

    public function test_resume_after_unavailable_original_and_multiple_pages(): void
    {
        $this->ids = range(101, 105);
        $this->broken = 102;
        $this->events = [['invoice_id' => 105, 'id' => 29, 'status_code' => 'fr:203']];
        $this->post($this->url('sync'))->assertSessionHas('error');
        $this->assertSame(101, $this->link->refresh()->incoming_cursor);
        $this->assertSame(0, $this->link->event_cursor);
        $this->broken = 0;
        $this->load();
        $this->assertTrue($this->link->refresh()->more);
        $this->assertSame(0, $this->link->event_cursor);
        $this->load();
        $this->assertSame(29, $this->link->refresh()->event_cursor);
        $this->assertFalse($this->link->more);
        $this->assertSame('pdf', Doc::where('remote_id', 102)->first()->format);
        $this->assertSame('fr:203', Doc::where('remote_id', 105)->first()->state);
        $this->assertDatabaseCount('electronic_documents', 5);
    }

    public function test_automatic_schedule_requires_opt_in_and_backs_off_on_failure(): void
    {
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        Http::assertNothingSent();
        $this->post($this->url('automatic'), ['active' => 1])->assertSessionHas('success');
        $this->broken = 101;
        $this->artisan('einvoices:sync-partners')->assertFailed();
        $this->assertSame(1, $this->link->refresh()->failures);
        $this->broken = 0;
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        $this->assertDatabaseCount('electronic_documents', 0);
        $this->travel(6)->minutes();
        $this->artisan('einvoices:sync-partners')->assertSuccessful();
        $this->assertDatabaseCount('electronic_documents', 1);
        $this->assertSame(0, $this->link->refresh()->failures);
        $notices = $this->user->notifications()->get()->pluck('data.title')->all();
        $this->assertContains('Synchronisation interrompue', $notices);
        $this->assertContains('Synchronisation rétablie', $notices);
        $this->post($this->url('automatic'), ['active' => 0])->assertSessionHas('success');
        $this->assertFalse($this->link->refresh()->auto_sync);
        $this->assertEmpty($this->posts);
    }

    public function test_wrong_company_buyer_or_unexpected_xml_does_not_move_the_cursor(): void
    {
        $this->company = 72;
        $this->post($this->url('sync'))->assertSessionHas('error');
        $this->company = 71;
        $this->buyer = '123456789';
        $this->post($this->url('sync'))->assertSessionHas('error');
        $this->buyer = '999999998';
        $this->xml = '<html>erreur</html>';
        $this->post($this->url('sync'))->assertSessionHas('error');
        $this->assertSame(0, $this->link->refresh()->incoming_cursor);
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_reception_permission_and_external_actions_default_to_closed(): void
    {
        $this->link->update(['request_reception' => false]);
        $this->post($this->url('sync'))->assertSessionHas('error');
        Http::assertNothingSent();
        $this->link->update(['request_reception' => true]);
        $doc = $this->load();
        config(['einvoicing.partner.reply' => false]);
        $this->post($this->url('reply', $doc), ['decision' => 'approve', 'confirm' => 1])->assertSessionHas('error');
        $this->assertEmpty($this->posts);
    }

    public function test_monitor_excludes_sandbox_and_short_waits_and_separates_rejections(): void
    {
        $doc = $this->load();
        $doc->update(['state' => 'pending']);
        $this->assertSame(0, array_sum(PilotHealth::counts()));
        $this->travel(16)->minutes();
        $this->assertSame(1, array_sum(PilotHealth::counts()));
        $doc->update(['state' => 'uncertain']);
        $this->assertSame(1, array_sum(PilotHealth::counts()));
        $doc->update(['state' => 'fr:213']);
        $this->assertSame(1, PilotHealth::counts()['Rejets techniques']);
        $doc->update(['state' => 'ppf-error']);
        $this->assertSame(1, PilotHealth::counts()['Retours fiscaux à contrôler']);
        $doc->update(['scope' => 'sandbox:71']);
        $this->assertSame(0, array_sum(PilotHealth::counts()));
    }

    public function test_incidents_are_local_to_the_principal_and_deduplicated_until_recovery(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $this->link->update(['auto_sync' => true]);
        $this->assertSame(0, array_sum(PilotHealth::counts()));
        $this->travel(31)->minutes();
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(1, $admin->notifications()->count());
        $notice = $admin->notifications()->firstOrFail()->data;
        $this->assertStringEndsWith('/admin/facturation-electronique#incidents', $notice['action_url']);
        $this->assertStringNotContainsString('fake-token', json_encode($notice));
        $this->assertSame(0, $this->user->notifications()->count());
        $this->actingAs($admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Points à vérifier');
        $this->link->update(['synced_at' => now()]);
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->get(route('admin.einvoices'))->assertDontSee('Points à vérifier');
        $this->link->update(['failures' => 1]);
        $this->artisan('einvoices:monitor-pilot')->assertSuccessful();
        $this->assertSame(2, $admin->notifications()->count());
        Http::assertNothingSent();
    }

    public function test_production_diagnostics_exclude_secrets_and_are_owner_admin_only(): void
    {
        $this->get(route('admin.einvoices'))->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Préparer l’accès')->assertDontSee('secret-test')->assertDontSee('fake-token');
    }
}
