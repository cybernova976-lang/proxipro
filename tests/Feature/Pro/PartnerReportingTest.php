<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Doc;
use App\Models\ProInvoice;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerApi;
use App\Services\EInvoicing\PartnerReporting;
use App\Services\EInvoicing\Reporting;
use App\Services\EInvoicing\ReportSchedule;
use Illuminate\Support\Facades\DB;
use App\Services\InvoiceReceipts;
use App\Support\DocumentTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PartnerReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $submitted = [];

    private array $events = [];

    private string $vat = 'monthly';

    private bool $lose = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->completeForVerification()->create(['account_type' => 'professionnel', 'is_active' => true, 'siret' => Example::invoice('sale')->seller_snapshot['siret'], 'identity_verified' => true, 'company_name' => 'Atelier fictif']);
        $this->actingAs($this->user);
        Link::create(['user_id' => $this->user->id, 'client_id' => 'client-prod', 'company_id' => 51, 'siren' => '999999998', 'verified_siren' => '999999998', 'expires_at' => now()->addHour(),
            'company_status' => 'verified', 'identity_status' => 'verified', 'tokens' => ['access' => 'fake-token']]);
        config(['einvoicing.partner' => ['client_id' => 'client-prod', 'secret' => 'secret-test', 'pilot_ids' => [(string) $this->user->id], 'auto_sync' => true, 'receive' => true, 'reply' => true, 'send' => true, 'report' => true]]);
        ApprovedPilot::seed(Link::sole());
        Http::preventStrayRequests();
        Http::fake([PartnerApi::HOST.'/*' => function (Request $request) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            if ($request->method() === 'POST') {
                if ($path === 'validation_reports') {
                    return Http::response(['data' => [['is_valid' => true]]]);
                }
                if ($path === 'invoices') {
                    parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
                    $this->assertSame('B2BInt', $query['processing_rule']);
                    $this->assertStringStartsWith('%PDF-', $request->body());

                    return Http::response(['id' => 544, 'company_id' => 51, 'direction' => 'out'] + $query);
                }
                if ($path === 'invoice_events') {
                    $this->events[] = ['id' => count($this->events) + 10] + $request->data();

                    return Http::response(end($this->events));
                }
                $item = $request['data'][0];
                $response = ['id' => count($this->submitted) + 1, 'status' => 'pending'] + $item;
                $this->submitted[] = $response;

                return $this->lose ? Http::response([], 504) : Http::response(['data' => [$response]]);
            }

            return Http::response(match ($path) {
                'me' => str_contains($request->url(), 'companies/me') ? ['env' => 'production', 'id' => 51, 'number_scheme' => 'fr_siren', 'number' => '999999998', 'formal_name' => 'Ma société', 'vat_regime' => $this->vat, 'has_vat_on_debits' => false] : ['client_id' => 'client-prod', 'company_verification_status' => 'verified', 'user_identity_verification_status' => 'verified'],
                'invoice_events' => ['data' => $this->events, 'has_after' => false],
                'b2c_transactions','b2c_payments' => ['data' => $this->submitted, 'has_more' => false],
                default => throw new \LogicException($path)
            });
        }]);
    }

    private function issue(string $kind = 'consumer'): ProInvoice
    {
        $invoice = Example::invoice($kind);
        $invoice->client_email = 'exemple@example.test';
        $invoice->user_id = $this->user->id;
        $invoice->save();

        return $invoice->fresh();
    }

    private function payload(ProInvoice $invoice, string $amount): array
    {
        return ['status' => 'paid', 'payment_method' => 'carte', 'amount' => $amount, 'expected_balance' => $invoice->fresh()->balance(), 'receipt_key' => (string) Str::uuid(), 'received_on' => today()->toDateString()];
    }

    private function pay(ProInvoice $invoice, string $amount): void
    {
        $this->put(route('pro.invoices.status', $invoice), $this->payload($invoice, $amount))->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function entry(Doc $doc, string $key = 'sale'): array
    {
        $doc->refresh();
        $data = Reporting::prepare(ProInvoice::findOrFail($doc->pro_invoice_id), $doc->metadata['route']);
        $rows = PartnerReporting::items($doc, $data);

        return ['entry' => $key, 'fingerprint' => $rows[$key]['fingerprint'], 'confirm' => 1];
    }

    private function send(Doc $doc, string $key = 'sale'): void
    {
        $this->post(route('pro.einvoices.partner.report', $doc), $this->entry($doc, $key))->assertSessionHas('success');
    }

    private function permission(Doc $doc): array
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        DB::table('einvoice_grants')->update(['actor_id' => $admin->id, 'scope_siret' => $this->user->siret,
            'allow_reports' => true, 'monthly_limit' => 3]);
        $data = Reporting::prepare(ProInvoice::findOrFail($doc->pro_invoice_id), $doc->metadata['route']);

        return ['active' => 1, 'grant' => DB::table('einvoice_grants')->value('id'), 'confirm' => '1',
            'review' => ReportSchedule::review(PartnerReporting::items($doc, $data))];
    }

    public function test_scheduled_sale_waits_for_receipt_before_following_recorded_payments(): void
    {
        $invoice = $this->issue();
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, null);
        $payload = $this->permission($doc);
        $url = route('pro.einvoices.partner.scheduleReport', $doc);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Programmer les déclarations');
        $this->post($url, ['confirm' => '0'] + $payload)->assertSessionHasErrors('confirm');
        $this->post($url, ['review' => str_repeat('0', 64)] + $payload)->assertSessionHas('error');
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->post($url, $payload)->assertSessionHas('success');
        Http::assertNothingSent();
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->assertCount(1, $this->submitted);
        $this->pay($invoice, '45');
        $this->travel(6)->minutes();
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->assertCount(1, $this->submitted);
        $this->submitted[0]['status'] = 'sent';
        $this->travel(6)->minutes();
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->travel(6)->minutes();
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->assertCount(2, $this->submitted);
        $this->assertDatabaseCount('einvoice_auto_usage', 2);
        $this->assertDatabaseCount('einvoice_approvals', 0);
        $this->post($url, ['active' => 0, 'grant' => $payload['grant']])->assertSessionHas('success');
        $this->assertSame('stopped', ReportSchedule::current($this->user, $doc)->state);
    }

    public function test_scheduled_receipts_finish_after_a_confirmed_full_collection(): void
    {
        $invoice = $this->issue();
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, null);
        $this->pay($invoice, '300');
        $this->post(route('pro.einvoices.partner.scheduleReport', $doc), $this->permission($doc))->assertSessionHas('success');
        foreach ([0, 1] as $idx) {
            $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
            $this->submitted[$idx]['status'] = 'sent';
            $this->travel(6)->minutes();
            $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
            $this->travel(6)->minutes();
        }
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->assertSame('done', ReportSchedule::current($this->user, $doc)->state);
        $this->assertCount(2, $this->submitted);
    }

    public function test_scheduled_uncertain_response_requires_review_without_replay(): void
    {
        $doc = app(Archive::class)->member($this->user, $this->issue()->id, 'france', false, null);
        $this->post(route('pro.einvoices.partner.scheduleReport', $doc), $this->permission($doc))->assertSessionHas('success');
        $this->lose = true;
        $this->artisan('einvoices:scheduled-reports')->assertFailed();
        $this->assertSame('review', ReportSchedule::current($this->user, $doc)->state);
        $this->assertSame('uncertain', $doc->fresh()->state);
        $this->travel(10)->minutes();
        $this->artisan('einvoices:scheduled-reports')->assertSuccessful();
        $this->assertCount(1, $this->submitted);
    }

    public function test_installments_across_months_balance_and_no_double_count_on_settlement(): void
    {
        $this->travelTo(today()->startOfMonth()->addDays(3));
        $invoice = $this->issue();
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, null);
        $this->pay($invoice, '104.55');
        $this->assertSame(195.45, $invoice->refresh()->balance());
        $deductions = app(\App\Services\InvoiceAdjustments::class)->deductionLines($invoice);
        $this->assertSame(195.45, $deductions['net']);
        $this->assertSame(-104.55, $deductions['lines'][0]['amount']);
        $this->assertTrue($invoice->canRecordPayment());
        $this->assertSame('partial', $doc->events()->latest('id')->value('code'));
        $this->get(route('pro.dashboard'))->assertOk()->assertSee('104,55 €')->assertSee('195,45 €')->assertSee('Fournisseurs');
        $this->get(route('pro.invoices.show', $invoice))->assertOk()->assertSee('Encaisser le solde');
        $this->travel(1)->months();
        $this->flushSession();
        $this->actingAs($this->user);
        $this->pay($invoice, '195.45');
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(0.0, $invoice->balance());
        $this->assertSame(300.0, InvoiceReceipts::collected($this->user));
        $this->assertSame(195.45, InvoiceReceipts::collected($this->user, now()->startOfMonth()));
        $this->get(route('pro.dashboard'))->assertOk()->assertViewHas('trend', fn ($trend) => $trend->last()['amount'] === 195.45);
        $this->assertSame($doc->bytes(), $doc->fresh()->bytes());
    }

    public function test_overpayment_stale_forms_replay_and_future_payment_are_rejected(): void
    {
        $invoice = $this->issue();
        $url = route('pro.invoices.status', $invoice);
        $repeat = $this->payload($invoice, '100.00');
        $this->put($url, $this->payload($invoice, '301'))->assertSessionHasErrors('amount');
        $this->put($url, ['received_on' => today()->addDay()->toDateString()] + $repeat)->assertSessionHasErrors('received_on');
        $this->put($url, $repeat)->assertSessionHasNoErrors();
        $this->put($url, $repeat)->assertSessionHasErrors('amount');
        $this->put($url, ['expected_balance' => 200] + $repeat)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('pro_invoice_receipts', 1);
        $this->actingAs(User::factory()->completeForVerification()->create(['account_type' => 'professionnel']));
        $this->put($url, $repeat)->assertNotFound();
    }

    public function test_explicit_vat_split_and_complement_on_final_payment(): void
    {
        $invoice = $this->issue();
        $items = [['description' => 'A', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => 10], ['description' => 'B', 'quantity' => 1, 'unit_price' => 100]];
        $invoice->update(DocumentTotals::compute($items, 20));
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, null);
        $url = route('pro.invoices.status', $invoice);
        $data = $this->payload($invoice, '100');
        $this->put($url, $data)->assertSessionHasErrors('parts');
        $this->put($url, $data + ['parts' => [40, 60]])->assertSessionHasNoErrors();
        $this->pay($invoice, '130');
        $report = Reporting::prepare($invoice->refresh(), $doc->metadata['route']);
        $payments = array_values($report['receipts']);
        $this->assertSame(['40.00', '60.00'], array_column($payments[0]['subtotals'], 'amount'));
        $this->assertSame(['70.00', '60.00'], array_column($payments[1]['subtotals'], 'amount'));
        $this->assertArrayNotHasKey('payment', $report);
    }

    public function test_controlled_reporting_requires_approval_even_for_a_trusted_sender(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $doc = app(Archive::class)->member($this->user, $this->issue()->id, 'france', false, null);
        $link = Link::sole();
        \App\Services\EInvoicing\InvoiceTrust::change($admin, $this->user, [
            'mode' => 'trusted', 'grant' => \App\Services\EInvoicing\PartnerGrants::latest($link)->id,
            'siren' => $link->siren, 'confirm' => 'on', 'previous' => 0,
        ]);
        $this->send($doc);
        Http::assertNothingSent();
        $row = \Illuminate\Support\Facades\DB::table('einvoice_approvals')->first();
        $this->assertSame('report', $row->action);
        $this->actingAs($admin)->get(route('admin.einvoices.approvals'))->assertOk()->assertSee('Vente à un particulier');
        $this->post(route('admin.einvoices.decide', $row->id), [
            'decision' => 'approved', 'siren' => $row->siren, 'confirm' => 'on', 'fingerprint' => $row->fingerprint,
        ])->assertSessionHas('success');
        Http::assertNothingSent();
        $this->actingAs($this->user);
        $this->send($doc);
        $this->assertCount(1, $this->submitted);
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'report', 'state' => 'done']);
    }

    public function test_consumer_transactions_and_receipts_are_distinct_and_anonymous(): void
    {
        $invoice = $this->issue();
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, null);
        $this->pay($invoice, '45');
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Vérifier avant transmission');
        $this->send($doc);
        $this->send($doc, 'payment-'.$invoice->receipts()->first()->id);
        $this->post(route('pro.einvoices.partner.report', $doc), $this->entry($doc))->assertSessionHas('error');
        $this->assertCount(2, $this->submitted);
        $this->assertSame('45.00', $this->submitted[1]['subtotals'][0]['amount']);
        $this->assertStringNotContainsString('Client fictif', json_encode($this->submitted));
        $this->assertStringNotContainsString('@', json_encode($this->submitted));
        $this->assertSame('collection', $doc->refresh()->state);
        $this->submitted[0]['status'] = 'sent';
        $this->post(route('pro.einvoices.partner.checkReport', $doc), ['entry' => 'sale'])->assertSessionHas('success');
        $this->assertSame('collection', $doc->refresh()->state);
        $this->assertSame('report-pending', $doc->events()->where('token', 'result-sale')->value('code'));
        $this->get(route('pro.einvoices.show', $doc))->assertSee('Données envoyées à l’administration');
        $this->submitted[1]['status'] = 'error';
        $this->post(route('pro.einvoices.partner.checkReport', $doc), ['entry' => 'payment-'.$invoice->receipts()->first()->id])->assertSessionHas('success');
        $this->assertSame('report-error', $doc->refresh()->state);
        $this->post(route('pro.einvoices.partner.checkReport', $doc), ['entry' => 'sale'])->assertSessionHas('success');
        $this->assertSame('report-error', $doc->refresh()->state);
        $this->assertCount(2, $this->submitted);
    }

    public function test_missing_fiscal_settings_changed_payload_and_disabled_flag_prevent_post(): void
    {
        $i = $this->issue();
        $doc = app(Archive::class)->member($this->user, $i->id, 'france', false, null);
        $data = $this->entry($doc);
        $url = route('pro.einvoices.partner.report', $doc);
        $this->post($url, ['confirm' => 0] + $data)->assertSessionHasErrors('confirm');
        $this->post($url, ['fingerprint' => str_repeat('a', 64)] + $data)->assertSessionHas('error');
        $this->vat = '';
        $this->post($url, $data)->assertSessionHas('error');
        config(['einvoicing.partner.report' => false]);
        $this->post($url, $data)->assertSessionHas('error');
        $this->assertEmpty($this->submitted);
        $this->assertSame('prepared', $doc->refresh()->state);
    }

    public function test_lost_consumer_response_can_be_checked_without_a_second_declaration(): void
    {
        $i = $this->issue();
        $doc = app(Archive::class)->member($this->user, $i->id, 'france', false, null);
        $this->lose = true;
        $this->post(route('pro.einvoices.partner.report', $doc), $this->entry($doc))->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->refresh()->state);
        $this->submitted[0]['status'] = 'sent';
        $this->post(route('pro.einvoices.partner.checkReport', $doc), ['entry' => 'sale'])->assertSessionHas('success');
        $this->assertSame('report', $doc->refresh()->state);
        $this->assertTrue($doc->events()->where('code', 'report-sent')->exists());
        $this->assertCount(1, $this->submitted);
    }

    public function test_domestic_two_payments_report_two_distinct_collection_events(): void
    {
        $invoice = $this->issue('sale');
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, '0225:999999980');
        Archive::log($doc, 'intent-submit', 'request', ['company' => 51]);
        $doc->update(['remote_id' => 88, 'state' => 'fr:203']);
        $this->pay($invoice, '110.25');
        $this->pay($invoice, '189.75');
        foreach ($invoice->receipts()->orderBy('id')->get() as $receipt) {
            $this->send($doc, 'payment-'.$receipt->id);
        }
        $this->assertSame('fr:212', $doc->refresh()->state);
        $this->assertCount(2, $this->events);
        $this->assertSame('110.25', data_get($this->events, '0.details.0.reported_data.0.amount'));
        $this->assertSame('189.75', data_get($this->events, '1.details.0.reported_data.0.amount'));
        $this->assertEmpty($this->submitted);
    }

    public function test_payment_after_archiving_does_not_change_original_or_allow_changed_invoice(): void
    {
        $invoice = $this->issue('sale');
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, '0225:999999980');
        $xml = $doc->xml;
        $this->pay($invoice, '51.72');
        $cii = app(\App\Services\EInvoicing\Cii::class);
        $this->assertTrue($cii->matchesArchive($doc, $invoice->refresh()));
        $old = $doc->metadata;
        unset($old['partial'], $old['paid_on']);
        $doc->metadata = $old;
        $this->assertTrue($cii->matchesArchive($doc, $invoice));
        $this->assertSame($xml, $doc->fresh()->xml);
        $invoice->invoice_number = 'CHANGED';
        $this->assertFalse($cii->matchesArchive($doc, $invoice));
    }

    public function test_international_requires_explicit_country_and_tax_confirmation_and_uses_separate_rule(): void
    {
        $invoice = $this->issue('sale');
        $seller = $invoice->seller_snapshot;
        $seller['commercial']['foreign_register'] = true;
        $invoice->update(['client_vat_number' => 'BE0123456789', 'client_registration_number' => '0123456789', 'client_address' => 'Rue fictive 12, 1000 Bruxelles', 'seller_snapshot' => $seller]);
        $params = ['destination' => 'other', 'operation' => 'france'];
        $this->get(route('pro.einvoices.prepare', ['id' => $invoice->id] + $params))->assertOk()->assertSee('Belgique');
        $this->post(route('pro.einvoices.generate', $invoice), $params)->assertSessionHasErrors(['country', 'tax_confirm']);
        $this->post(route('pro.einvoices.generate',$invoice),$params + ['country' => 'BE', 'tax_confirm' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $doc = Doc::firstOrFail();
        $this->assertSame('international',$doc->circuit);
        $this->assertStringContainsString('<ram:CountryID>BE</ram:CountryID>', $doc->xml);
        $this->assertStringContainsString('<ram:PostcodeCode>1000</ram:PostcodeCode>', $doc->xml);
        $this->assertStringContainsString('<ram:CityName>Bruxelles</ram:CityName>', $doc->xml);
        $this->assertNull($doc->metadata['buyer']);
        $this->send($doc,'submit');
        $this->assertSame(544,$doc->refresh()->remote_id);
        $this->assertSame('api:uploaded',$doc->state);
    }
}
