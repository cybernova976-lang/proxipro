<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\User;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Cii;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\Reporting;
use App\Services\EInvoicing\Routing;
use App\Services\EInvoicing\SandboxPair;
use App\Services\EInvoicing\SuperPdp;
use DomainException;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class EInvoicingTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private const API = 'https://api.superpdp.tech/v1.beta/';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->member = User::factory()->create();
        $this->actingAs($this->member);
    }

    private function issued(string $scenario = 'sale'): ProInvoice
    {
        $invoice = Example::invoice($scenario);
        $invoice->client_email = 'client@example.test';
        $invoice->user_id = $this->member->id;
        $invoice->save();

        return $invoice;
    }

    private function configure(string $environment = 'sandbox', array $responses = []): void
    {
        config(['einvoicing.sandbox' => [
            'user_id' => $this->member->id, 'company_id' => 42, 'client_id' => 'example', 'secret' => 'test-only',
            'seller' => '999999998', 'buyer' => '999999980',
        ]]);
        Http::fake($responses + [
            'https://api.superpdp.tech/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            self::API.'companies/me' => Http::response(['id' => 42, 'env' => $environment,
                'number_scheme' => 'fr_siren', 'number' => '999999998', 'vat_regime' => 'monthly']),
            self::API.'french_directory/entries*' => Http::response(['data' => [
                ['company' => ['number' => '999999980'], 'identifier' => '0225:999999980', 'is_active' => true],
                ['company' => ['number' => '999999980'], 'identifier' => '0225:999999980_OLD', 'is_active' => false],
                ['company' => ['number' => '999999998'], 'identifier' => '0225:999999998', 'is_active' => true],
            ]]),
            self::API.'validation_reports' => Http::response(['data' => [['is_valid' => true]]]),
        ]);
    }

    private function sample(string $scenario = 'sale'): Document
    {
        $this->post(route('pro.einvoices.sample'), ['scenario' => $scenario])->assertRedirect();

        return Document::where('slot', $scenario)->firstOrFail();
    }

    public function test_read_only_probe_validates_a_synthetic_file_and_never_submits(): void
    {
        $this->configure('sandbox', [self::API.'invoices?*' => Http::response(['data' => []])]);
        $this->artisan('einvoices:check-pilot')->assertSuccessful();
        Http::assertNothingSent();
        $this->artisan('einvoices:check-pilot --sandbox')->expectsOutputToContain('validés sans dépôt')->assertSuccessful();
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET' && ! in_array(basename($request->url()), ['token', 'validation_reports']));
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_probe_refuses_a_production_company_even_with_a_token(): void
    {
        $this->configure('production');
        $this->artisan('einvoices:check-pilot --sandbox')->assertFailed();
        Http::assertSentCount(2);
    }

    public function test_private_generation_checks_totals_and_preserves_a_single_encrypted_original(): void
    {
        $invoice = $this->issued();
        $url = route('pro.einvoices.generate', $invoice);
        $this->get(route('pro.einvoices.index'))->assertOk()->assertSee($invoice->invoice_number);
        $this->get($url.'?destination=france')->assertOk()->assertSee('Facturation électronique B2B');
        $this->post($url, ['destination' => 'france', 'operation' => 'france', 'address' => '0225:999999998'])->assertSessionHas('error');
        $this->assertDatabaseCount('electronic_documents', 0);
        $params = ['destination' => 'france', 'operation' => 'france', 'address' => '0225:999999980'];
        $this->post($url, $params)->assertRedirect()->assertSessionHas('success');
        $doc = Document::firstOrFail();
        $this->post($url, $params)->assertRedirectToRoute('pro.einvoices.show', $doc);
        $this->assertDatabaseCount('electronic_documents', 1);
        $this->assertStringNotContainsString('Studio', $doc->getRawOriginal('metadata'));
        $this->assertStringNotContainsString('<rsm:', $doc->getRawOriginal('xml'));
        $this->assertStringNotContainsString(base64_encode('%PDF-1'), $doc->getRawOriginal('original'));
        $this->assertStringContainsString('factur-x.xml', $doc->bytes());
        // CPDF stores the XMP metadata in a FlateDecode stream.
        $this->assertSame(1, preg_match('~/Type /Metadata\s+/Subtype /XML\s+/Length (\d+) >>\s*stream\r?\n~', $doc->bytes(), $match, PREG_OFFSET_CAPTURE));
        $xmp = gzuncompress(substr($doc->bytes(), $match[0][1] + strlen($match[0][0]), (int) $match[1][0]));
        $this->assertStringContainsString('pdfaid:part>3', $xmp);
        $this->assertStringContainsString('fx:ConformanceLevel>EN 16931', $xmp);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Factur-X prêt')->assertDontSee('Déposer la facture fictive')
            ->assertSee('Étape 2 sur 8 · Factur-X')->assertSee('data-art="1"', false)->assertDontSee('data-art="7"', false)
            ->assertSee('aria-current="step"', false)->assertSee('href="#journal-facture"', false)
            ->assertDontSee(route('pro.einvoices.simulator'));
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertOk()->assertContent($doc->bytes());
        $this->get(route('pro.einvoices.download', [$doc, 'xml']))->assertOk()->assertContent($doc->xml);
        $this->get(route('pro.einvoices.download', [$doc, 'journal']))->assertOk()->assertJsonPath('sha256', $doc->digest);
        $this->post(route('pro.einvoices.act', $doc), ['action' => 'submit'])->assertSessionHas('error');
        $this->assertSame('sent', $invoice->fresh()->status);
        Http::assertNothingSent();
        DB::table('electronic_documents')->where('id', $doc->id)->update(['digest' => str_repeat('0', 64)]);
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertSessionHas('error');
    }

    public function test_isolation_and_expired_trial_keep_archives_readable_without_new_writes(): void
    {
        $invoice = $this->issued();
        $doc = $this->sample();
        $this->actingAs(User::factory()->create());
        $this->get(route('pro.einvoices.show', $doc))->assertNotFound();
        $this->get(route('pro.einvoices.prepare', $invoice))->assertNotFound();
        $this->get(route('pro.einvoices.download', [$doc, 'journal']))->assertNotFound();
        $this->post(route('pro.einvoices.act', $doc), ['action' => 'submit'])->assertNotFound();
        $this->post(route('pro.einvoices.generate', $invoice), ['destination' => 'france', 'operation' => 'france'])->assertNotFound();
        $this->actingAs($this->member);
        DB::table('document_trials')->insert(['user_id' => $this->member->id, 'started_at' => now()->subDays(8)]);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertDontSee('Déposer la facture fictive');
        $this->get(route('pro.einvoices.download', [$doc, 'original']))->assertOk();
        $this->postJson(route('pro.einvoices.act', $doc), ['action' => 'submit'])->assertForbidden();
        $this->postJson(route('pro.einvoices.sample'), ['scenario' => 'consumer'])->assertForbidden();
        $this->assertDatabaseCount('electronic_documents', 1);
    }

    public function test_cii_escapes_text_reconciles_vat_and_never_uses_drafts(): void
    {
        $i = Example::invoice('sale');
        $i->client_name = 'Été & Compagnie <Test>';
        $items = $i->items;
        $items[1]['tax_rate'] = 10;
        $i->items = $items;
        $i->tax_amount = 43;
        $i->total = 293;
        $cii = new Cii;
        $xml = $cii->build($i, 'france', '0225:999999980');
        $parser = new DOMDocument;
        $this->assertTrue($parser->loadXML($xml, LIBXML_NONET));
        $this->assertStringContainsString('Été &amp; Compagnie &lt;Test&gt;', $xml);
        $this->assertStringContainsString('>293.00</ram:DuePayableAmount>', $xml);
        $this->assertSame(2, substr_count($xml, '<ram:CalculatedAmount>'));
        $i->tax_amount = 44;
        try {
            $cii->build($i, 'france');
            self::fail('Inconsistent tax accepted');
        } catch (DomainException $e) {
            $this->assertStringContainsString('totaux', $e->getMessage());
        }
        $i->status = 'draft';
        $this->expectException(DomainException::class);
        $cii->build($i, 'france');
    }

    public function test_territories_exemptions_and_reporting_are_not_inferred_from_the_postcode(): void
    {
        $i = Example::invoice('sale');
        foreach (['france' => 'invoice', 'reunion' => 'invoice', 'guyane' => 'international', 'other' => 'international'] as $to => $expected) {
            $this->assertSame($expected, Routing::diagnose($i, $to)['route']);
        }
        $this->assertSame('public', Routing::diagnose($i, 'france', true)['route']);
        $this->assertSame('review', Routing::diagnose($i)['route']);
        $s = $i->seller_snapshot;
        $s['commercial']['territory'] = 'mayotte';
        $s['commercial']['vat_regime'] = 'local';
        $i->seller_snapshot = $s;
        $this->assertSame('outside', Routing::diagnose($i, 'mayotte')['route']);
        $this->assertSame('review', Routing::diagnose($i, 'mayotte', false, 'france')['route']);
        $this->assertSame('review', Routing::diagnose($i, 'france')['route']);
        $i = Example::invoice('consumer');
        $i->status = 'paid';
        $i->paid_at = now();
        $report = Reporting::prepare($i, Routing::diagnose($i, 'france'));
        $this->assertSame('TPS1', $report['transaction']['category_code']);
        $this->assertSame('300.00', $report['payment']['subtotals'][0]['amount']);
        $this->assertStringNotContainsString('Client fictif', json_encode($report));
        $s = $i->seller_snapshot;
        $s['commercial']['vat_debits'] = true;
        $i->seller_snapshot = $s;
        $this->assertFalse(Routing::diagnose($i, 'france')['collection']);
        $i->operation_type = 'mixed';
        $this->assertSame([], Reporting::prepare($i, Routing::diagnose($i, 'france')));
    }

    public function test_demo_never_contacts_a_partner_or_updates_sales(): void
    {
        $sale = $this->sample();
        $this->sample();
        $this->assertDatabaseCount('electronic_documents', 1);
        $this->post(route('pro.einvoices.act', $sale), ['action' => 'submit'])->assertSessionHas('success');
        $this->post(route('pro.einvoices.act', $sale), ['action' => 'submit'])->assertSessionHas('error');
        $this->post(route('pro.einvoices.act', $sale), ['action' => 'reject'])->assertSessionHas('success');
        $this->assertSame('fr:213', $sale->fresh()->state);
        $in = $this->sample('supplier');
        $this->post(route('pro.einvoices.act', $in), ['action' => 'refuse'])->assertSessionHas('error');
        $this->post(route('pro.einvoices.act', $in), ['action' => 'refuse', 'reason' => 'DOUBLE_FACT'])->assertSessionHas('success');
        $this->assertSame('fr:210', $in->fresh()->state);
        $this->assertDatabaseCount('pro_invoices', 0);
        Http::assertNothingSent();
    }

    public function test_credentials_for_production_are_rejected_before_directory_or_transfer(): void
    {
        $this->configure('production');
        $this->post(route('pro.einvoices.directory'))->assertSessionHas('error');
        Http::assertSentCount(2);
        $this->assertFalse(SuperPdp::enabled(User::factory()->create()));
    }

    public function test_daily_sync_is_disabled_without_credentials_and_can_recover_a_lost_receipt_without_resending(): void
    {
        $this->artisan('einvoices:sync-sandbox')->assertSuccessful();
        Http::assertNothingSent();
        $ref = (string) \Illuminate\Support\Str::uuid();
        $remote = ['id' => 46, 'company_id' => 42, 'direction' => 'out', 'external_id' => $ref];
        $this->configure('sandbox', [
            self::API.'invoices?direction=in*' => Http::response(['data' => []]),
            self::API.'invoices?direction=out*' => Http::response(['data' => [$remote]]),
            self::API.'invoices/46' => Http::response($remote),
            self::API.'invoice_events?*' => Http::response(['data' => [
                ['id' => 48, 'invoice_id' => 46, 'status_code' => 'fr:205'],
                ['id' => 49, 'invoice_id' => 46, 'status_code' => 'fr:212'],
                ['id' => 50, 'invoice_id' => 46, 'status_code' => 'api:sent'],
            ]]),
        ]);
        $doc = app(Archive::class)->sample($this->member, 'sale', ['0225:999999980'], '0225:999999980');
        $doc->update(['reference' => $ref, 'state' => 'uncertain']);
        $this->artisan('einvoices:sync-sandbox')->assertSuccessful();
        $this->assertSame(46, $doc->fresh()->remote_id);
        $this->assertSame('fr:212', $doc->fresh()->state);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/v1.beta/'));
    }

    public function test_sandbox_blocks_ambiguous_deposits_even_when_second_match_is_on_the_next_page(): void
    {
        $ref = (string) \Illuminate\Support\Str::uuid();
        $row = fn ($id) => ['id' => $id, 'company_id' => 42, 'direction' => 'out',
            'external_id' => in_array($id, [1, 11]) ? $ref : 'other-'.$id];
        $this->configure('sandbox', [
            self::API.'invoices?external_id=*' => Http::response($row(2)),
            self::API.'invoices?direction=out*' => Http::sequence()
                ->push(['data' => array_map($row, range(1, 10))])->push(['data' => [$row(11)]]),
        ]);
        $doc = app(Archive::class)->sample($this->member, 'sale', ['0225:999999980'], '0225:999999980');
        $doc->update(['reference' => $ref]);
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'submit'])->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->fresh()->state);
        $this->post($url, ['action' => 'refresh'])->assertSessionHas('error');
        $this->post($url, ['action' => 'submit'])->assertSessionHas('error');
        $this->assertNull($doc->fresh()->remote_id);
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'invoices?external_id=')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'starting_after_id=10'));
        $this->assertTrue(PilotEvidence::sandbox()['review']);
    }

    public function test_sandbox_proofs_require_matching_invoice_and_remote_events_not_local_responses(): void
    {
        $remote = ['id' => 18, 'company_id' => 42, 'direction' => 'out', 'processing_rule' => 'B2B'];
        $details = Http::sequence();
        $events = Http::sequence();
        $this->configure('sandbox', [
            self::API.'invoices?external_id=*' => fn () => Http::response($remote + ['external_id' => Document::firstOrFail()->reference]),
            self::API.'invoices/18' => $details,
            self::API.'invoice_events?*' => $events,
            self::API.'invoice_events' => Http::response(['id' => 104, 'invoice_id' => 18, 'status_code' => 'fr:212']),
        ]);
        $doc = app(Archive::class)->sample($this->member, 'sale', ['0225:999999980'], '0225:999999980');
        $remote += ['external_id' => $doc->reference, 'en_invoice' => [
            'number' => $doc->metadata['number'], 'currency_code' => 'EUR', 'totals' => ['total_with_vat' => '300.00'],
            'seller' => ['legal_registration_identifier' => ['value' => '999999998']],
            'buyer' => ['legal_registration_identifier' => ['value' => '999999980'], 'electronic_address' => ['value' => '999999980']],
        ]];
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'submit'])->assertSessionHas('success');
        foreach (['external_id', 'en_invoice.number', 'en_invoice.currency_code', 'en_invoice.buyer.electronic_address.value',
            'en_invoice.seller.legal_registration_identifier.value', 'en_invoice.totals.total_with_vat'] as $field) {
            $bad = $remote;
            data_set($bad, $field, '299.99');
            $details->push($bad);
            $this->post($url, ['action' => 'refresh'])->assertSessionHas('error');
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/invoice_events'));
        $this->assertSame(1, array_sum(PilotEvidence::sandbox()['sale']));
        $details->push($remote)->push($remote)->push($remote);
        $events->push(['data' => [
            ['id' => 102, 'invoice_id' => 18, 'status_code' => 'fr:202'],
            ['id' => 103, 'invoice_id' => 18, 'status_code' => 'fr:203'],
        ]])->push(['data' => [['id' => 104, 'invoice_id' => 18, 'status_code' => 'fr:212']]]);
        $this->post($url, ['action' => 'refresh'])->assertSessionHas('success');
        $this->post($url, ['action' => 'payment'])->assertSessionHas('success');
        $this->assertSame(4, array_sum(PilotEvidence::sandbox()['sale']));
        $this->post($url, ['action' => 'refresh'])->assertSessionHas('success');
        $this->post($url, ['action' => 'payment'])->assertSessionHas('error');
        $this->assertSame(5, array_sum(PilotEvidence::sandbox()['sale']));
        $this->assertSame(0, array_sum(PilotEvidence::counts()));
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Parcours de test SUPER PDP')
            ->assertDontSee($doc->reference)->assertDontSee($doc->metadata['number'])->assertDontSee($doc->digest);
        config(['einvoicing.sandbox.company_id' => 55]);
        $this->assertSame(0, array_sum(PilotEvidence::sandbox()['sale']));
    }

    public function test_deposit_is_deducted_once_from_the_balance_of_a_1200_euro_invoice(): void
    {
        $invoice = $this->issued();
        $invoice->update([
            'items' => [['description' => 'Travaux', 'quantity' => 1, 'unit_price' => 1000, 'total' => 1000]],
            'subtotal' => 1000, 'tax_amount' => 200, 'total' => 1200, 'deposit_deducted' => 360,
        ]);
        $doc = app(Archive::class)->member($this->member, $invoice->id, 'france', false, '0225:999999980');
        $this->assertStringContainsString('>1200.00</ram:GrandTotalAmount>', $doc->xml);
        $this->assertStringContainsString('>360.00</ram:TotalPrepaidAmount>', $doc->xml);
        $this->assertStringContainsString('>840.00</ram:DuePayableAmount>', $doc->xml);
        $this->assertSame([], $doc->metadata['reporting']);
    }

    public function test_sandbox_directory_submission_receipt_and_synchronization_are_idempotent(): void
    {
        $out = ['id' => 11, 'company_id' => 42, 'direction' => 'out'];
        $in = ['id' => 12, 'company_id' => 42, 'direction' => 'in', 'en_invoice' => ['number' => 'EX-009']];
        $this->configure('sandbox', [
            self::API.'invoices?external_id=*' => fn () => Http::response($out + ['external_id' => Document::firstOrFail()->reference]),
            self::API.'invoices/11' => fn () => Http::response($out + ['external_id' => Document::firstOrFail()->reference]),
            self::API.'invoice_events?*' => Http::response(['data' => [[
                'id' => 49, 'invoice_id' => 11, 'status_code' => 'fr:200',
            ]]]),
            self::API.'invoices?direction=in*' => Http::sequence()->push(['data' => [$in]])->push(['data' => []]),
            self::API.'invoices/12' => Http::response($in),
            self::API.'invoices/12/download' => Http::response('<Invoice/>', 200, ['Content-Type' => 'application/xml']),
            self::API.'invoice_events' => Http::response(['invoice_id' => 12, 'id' => 53, 'status_code' => 'fr:205']),
        ]);
        $this->post(route('pro.einvoices.directory'))->assertSessionHas('fx_addresses', ['0225:999999980']);
        $this->post(route('pro.einvoices.sample'), ['scenario' => 'sale', 'address' => '0225:999999980_OLD'])->assertSessionHas('error');
        $this->post(route('pro.einvoices.sample'), ['scenario' => 'sale', 'address' => '0225:999999980'])->assertRedirect();
        $doc = Document::firstOrFail();
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'submit'])->assertSessionHas('success');
        $this->assertSame(11, $doc->fresh()->remote_id);
        $this->post($url, ['action' => 'submit'])->assertSessionHas('error');
        foreach ([1, 2] as $pass) {
            $this->post($url, ['action' => 'refresh'])->assertSessionHas('success');
            $this->post(route('pro.einvoices.receive'))->assertSessionHas('success');
        }
        $this->assertSame('fr:200', $doc->fresh()->state);
        $this->assertSame(1, $doc->events()->where('remote_id', 49)->count());
        $this->assertDatabaseCount('electronic_documents', 2);
        $supplier = Document::where('direction', 'in')->firstOrFail();
        $this->assertSame('<Invoice/>', $supplier->bytes());
        $this->post(route('pro.einvoices.act', $supplier), ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame('fr:205', $supplier->fresh()->state);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/invoices?external_id=')
            && $r->hasHeader('Content-Type', 'application/pdf') && $r->body() === $doc->bytes());
    }

    public function test_buyer_refusal_sends_the_buyer_reason_and_blocks_a_second_response(): void
    {
        $this->configure('sandbox', [
            self::API.'invoice_events' => Http::response(['invoice_id' => 28, 'id' => 91, 'status_code' => 'fr:210']),
        ]);
        $doc = app(Archive::class)->receive($this->member, ['id' => 28], '<Invoice/>', 'xml');
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'refuse', 'reason' => 'DOUBLON'])->assertSessionHas('error');
        Http::assertNothingSent();
        $this->assertSame('incoming', $doc->fresh()->state);
        $this->post($url, ['action' => 'refuse', 'reason' => 'DOUBLE_FACT'])->assertSessionHas('success');
        $this->assertSame('fr:210', $doc->fresh()->state);
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'invoice_events'
            && $r['status_code'] === 'fr:210' && $r['invoice_id'] === 28 && $r['details'] === [['reason' => 'DOUBLE_FACT']]);
        $this->post($url, ['action' => 'approve'])->assertSessionHas('error');
        Http::assertSentCount(3);
    }

    private function configurePair(bool $wrongCompany = false): void
    {
        $party = fn ($number, $id) => [
            'legal_registration_identifier' => ['scheme' => '0002', 'value' => $number],
            'electronic_address' => ['scheme' => '0225', 'value' => '315143296_'.$id],
        ];
        $sample = ['seller' => $party('000000002', 42), 'buyer' => $party('000000001', 43)];
        $this->configure('sandbox', [
            self::API.'companies/me' => Http::response(['id' => 42, 'env' => 'sandbox',
                'number_scheme' => 'sandbox', 'number' => $wrongCompany ? '000000001' : '000000002']),
            self::API.'directory_entries' => Http::response(['data' => [
                ['directory' => 'peppol', 'status' => 'created', 'identifier' => '0225:315143296_42'],
                ['directory' => 'peppol', 'status' => 'created', 'identifier' => '0225:315143296_42_replyto', 'is_replyto' => true],
            ]]),
            self::API.'invoices/generate_test_invoice?format=en16931' => Http::sequence()
                ->push($sample)->push(['buyer' => $party('000000001', 44)] + $sample)->push($sample),
            self::API.'invoices?external_id=*' => fn () => Http::response(['id' => 71, 'company_id' => 42,
                'direction' => 'out', 'external_id' => Document::firstOrFail()->reference]),
        ]);
        config(['einvoicing.sandbox.buyer_company_id' => '43', 'einvoicing.sandbox.seller' => '000000002',
            'einvoicing.sandbox.buyer' => '000000001']);
    }

    public function test_preconfigured_sandbox_uses_both_pinned_addresses_and_rechecks_before_sending(): void
    {
        $this->configurePair();
        $address = '0225:315143296_43';
        $this->post(route('pro.einvoices.directory'))->assertSessionHas('fx_addresses', [$address]);
        $this->post(route('pro.einvoices.sample'), ['scenario' => 'sale', 'address' => $address.'_replyto'])->assertSessionHas('error');
        $this->post(route('pro.einvoices.sample'), ['scenario' => 'sale', 'address' => $address])->assertRedirect();
        $doc = Document::firstOrFail();
        $this->assertSame('000000002', $doc->metadata['seller']);
        $this->assertSame('000000001', $doc->metadata['buyer']);
        $this->assertStringContainsString('schemeID="0225">315143296_42<', $doc->xml);
        $this->assertStringContainsString('schemeID="0225">315143296_43<', $doc->xml);
        $this->assertStringContainsString('schemeID="0002">000000001<', $doc->xml);
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'submit'])->assertSessionHas('error');
        $this->assertSame('prepared', $doc->fresh()->state);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/invoices?') || str_ends_with($r->url(), '/validation_reports'));
        $this->post($url, ['action' => 'submit'])->assertSessionHas('success');
        $this->assertSame(71, $doc->fresh()->remote_id);
        $consumer = $this->sample('consumer');
        $this->assertNull($consumer->metadata['buyer']);
        $this->assertStringNotContainsString('315143296_43', $consumer->xml);
        $this->assertFalse(SuperPdp::enabled(User::factory()->create()));
    }

    public function test_test_numbers_never_replace_registration_checks_or_allow_a_different_sender(): void
    {
        $this->configurePair(true);
        $this->post(route('pro.einvoices.directory'))->assertSessionHas('error');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'directory_entries'));
        $this->assertNull(Cii::siren('000000002'));
        $this->assertNull(Cii::siren('000000001'));
        $this->expectException(DomainException::class);
        app(Cii::class)->build(Example::invoice('sale', true), 'france', '0225:315143296_43');
    }

    public function test_pair_cannot_override_the_identity_of_a_persisted_invoice(): void
    {
        $this->configurePair();
        $invoice = Example::invoice('sale', true);
        $invoice->exists = true;
        $this->expectException(DomainException::class);
        app(Cii::class)->build($invoice, 'france', '0225:315143296_43', SandboxPair::configured());
    }

    public function test_rejected_sandbox_validation_never_uploads_or_changes_state(): void
    {
        $this->configure('sandbox', [self::API.'validation_reports' => Http::response(['data' => [['is_valid' => false]]])]);
        $doc = app(Archive::class)->sample($this->member, 'sale', ['0225:999999980'], '0225:999999980');
        $this->post(route('pro.einvoices.act', $doc), ['action' => 'submit'])->assertSessionHas('error');
        $this->assertSame('prepared', $doc->fresh()->state);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/invoices?'));
    }

    public function test_payment_and_credit_note_update_the_journal_without_rewriting_the_file(): void
    {
        $invoice = $this->issued();
        $doc = app(Archive::class)->member($this->member, $invoice->id, 'france', false, '0225:999999980');
        $this->put(route('pro.invoices.status', $invoice), ['status' => 'paid', 'payment_method' => 'virement'])->assertRedirect();
        $this->assertSame('recorded', $doc->events()->latest('id')->value('code'));
        $this->get(route('pro.einvoices.download', [$doc, 'reporting']))->assertOk()->assertJsonPath('event.0.reported_data.0.amount', '300.00');
        $this->post(route('pro.invoices.credit-note', $invoice), ['reason' => 'Marchandise reprise', 'scope' => 'total', 'confirm' => '1'])->assertRedirect();
        $this->assertSame('credited', $doc->events()->latest('id')->value('code'));
        $this->assertSame($doc->bytes(), $doc->fresh()->bytes());
        $this->get(route('pro.einvoices.download', [$doc, 'reporting']))->assertNotFound();
    }

    public function test_sandbox_reporting_sends_only_transaction_and_receipt_amounts(): void
    {
        $this->configure('sandbox', [
            self::API.'b2c_transactions' => Http::response(['data' => [['id' => 100]]]),
            self::API.'b2c_payments' => Http::response(['data' => [['id' => 101]]]),
        ]);
        $doc = $this->sample('consumer');
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'report'])->assertSessionHas('success');
        $this->post($url, ['action' => 'collection'])->assertSessionHas('success');
        $this->assertSame('collection', $doc->fresh()->state);
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'b2c_transactions' && $r['data'][0]['tax_total'] === '50.00'
            && ! str_contains($r->body(), 'Client fictif'));
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'b2c_payments' && $r['data'][0]['subtotals'][0]['amount'] === '300.00');
    }

    public function test_missing_company_vat_settings_do_not_lock_the_test_sale_or_create_a_remote_transaction(): void
    {
        $this->configurePair();
        $doc = $this->sample('consumer');
        $this->post(route('pro.einvoices.act', $doc), ['action' => 'report'])
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'régime de TVA'));
        $this->assertSame('prepared', $doc->fresh()->state);
        $this->assertSame(1, $doc->events()->count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/b2c_'));
    }

    public function test_ambiguous_remote_outcome_does_not_trigger_a_second_post(): void
    {
        $this->configure('sandbox', [self::API.'b2c_transactions' => Http::response([], 503)]);
        $doc = $this->sample('consumer');
        $url = route('pro.einvoices.act', $doc);
        $this->post($url, ['action' => 'report'])->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->fresh()->state);
        $this->post($url, ['action' => 'report'])->assertSessionHas('error');
        Http::assertSentCount(3);
    }
}
