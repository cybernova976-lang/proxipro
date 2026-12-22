<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Doc;
use App\Models\ProSubscription;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Cii;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\PurchaseLedger;
use App\Services\EInvoicing\Routing;
use App\Support\DemandPublicationContinuation;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

final class PurchaseLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private const PDF = "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function payload(): array
    {
        return [
            'pdf' => UploadedFile::fake()->createWithContent('facture.pdf', self::PDF),
            'number' => 'F2026-31', 'supplier' => 'Papeterie du Canal', 'issued' => '2025-01-03',
            'due' => '2025-02-01', 'group' => 'equipment', 'net' => '100', 'total' => '120,00', 'kind' => '380',
        ];
    }

    private function insert(array $overrides = []): Doc
    {
        $this->post(route('pro.einvoices.purchase'), $overrides + $this->payload())
            ->assertSessionHasNoErrors()->assertRedirectToRoute('pro.einvoices.purchases');

        return Doc::latest('id')->firstOrFail();
    }

    private function changes(): array
    {
        return ['due' => null, 'paid' => '2025-01-05', 'group' => 'software', 'version' => 0];
    }

    public function test_private_import_has_one_original_and_a_versioned_payment_log(): void
    {
        $this->get(route('pro.einvoices.purchases'))->assertOk()->assertSee('Dépenses fournisseurs');
        $this->assertSame('available', DocumentAccess::for($this->user)['state']);
        $doc = $this->insert();
        $this->assertSame('trial', DocumentAccess::for($this->user)['state']);
        $this->assertSame('20.00', $doc->metadata['vat']);
        $this->assertStringNotContainsString('Papeterie', DB::table('electronic_documents')->value('metadata'));
        $this->post(route('pro.einvoices.purchase'), $this->payload())->assertSessionHasErrors('pdf');
        $this->assertDatabaseCount('electronic_documents', 1);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Import personnel')->assertDontSee('Transmettre mon accord');
        $this->get(route('pro.einvoices.purchases', ['state' => 'late']))->assertOk()->assertSee('Papeterie du Canal')->assertSee('120,00 €');
        $url = route('pro.einvoices.classify', $doc);
        $this->patch($url, $this->changes())->assertSessionHas('success');
        $this->patch($url, $this->changes())->assertSessionHasErrors('version');
        $this->get(route('pro.einvoices.purchases', ['state' => 'paid', 'category' => 'software', 'month' => '2025-01']))
            ->assertOk()->assertSee('Papeterie du Canal')->assertSee('05/01/2025');
        $this->patch($url, ['paid' => null, 'version' => 1] + $this->changes())->assertSessionHas('success');
        $this->get(route('pro.einvoices.purchases', ['state' => 'undated']))->assertSee('Papeterie du Canal');
        $this->assertSame(self::PDF, $doc->refresh()->bytes());
        $this->assertSame(2, $doc->events()->where('code', 'expense')->count());
        $this->assertSame(0, array_sum(PilotEvidence::counts()));
        Http::assertNothingSent();
    }

    public function test_incomplete_files_and_contradictory_amounts_do_not_start_trial(): void
    {
        $this->post(route('pro.einvoices.purchase'), ['pdf' => UploadedFile::fake()->createWithContent('1.pdf', '%PDF-1.7')] + $this->payload())->assertSessionHasErrors('pdf');
        $this->post(route('pro.einvoices.purchase'), ['net' => '120.01'] + $this->payload())->assertSessionHasErrors('net');
        $this->assertSame('available', DocumentAccess::for($this->user)['state']);
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_denies_foreign_documents_and_never_treats_simulation_as_an_expense(): void
    {
        $doc = $this->insert();
        $this->actingAs($other = User::factory()->create());
        $example = app(Archive::class)->sample($other, 'supplier', [], null);
        $this->get(route('pro.einvoices.purchases'))->assertOk()->assertDontSee('Papeterie du Canal')->assertDontSee($example->metadata['number']);
        foreach ([$doc, $example] as $private) {
            $this->patch(route('pro.einvoices.classify', $private), $this->changes())->assertNotFound();
            $this->get(route('pro.einvoices.zip', $private))->assertNotFound();
        }
        $this->assertStringNotContainsString('Papeterie', $this->get(route('pro.einvoices.csv'))->streamedContent());
    }

    public function test_csv_filters_injection_and_archives_remain_available_after_expiry(): void
    {
        $doc = $this->insert(['supplier' => '=SUM(3+2)', 'number' => '+1234']);
        DB::table('document_trials')->where('user_id', $this->user->id)->update(['started_at' => now()->subDays(8)]);
        $this->get(route('pro.einvoices.purchases'))->assertOk()->assertSee('Votre essai est terminé')->assertDontSee('Modifier le suivi');
        $this->patchJson(route('pro.einvoices.classify', $doc), $this->changes())->assertForbidden();
        $this->postJson(route('pro.einvoices.purchase'), [])->assertForbidden();
        $csv = $this->get(route('pro.einvoices.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=SUM(3+2);'+1234", $csv);
        $this->assertStringContainsString(';100;20,00;120,00;', $csv);
        $this->assertStringNotContainsString('SUM', $this->get(route('pro.einvoices.csv', ['state' => 'paid']))->streamedContent());
        $this->get(route('pro.einvoices.archives'))->assertOk()->assertSee('Télécharger le lot 1');
        $download = $this->get(route('pro.einvoices.zip', $doc))->assertOk()->assertDownload();
        $zip = new ZipArchive;
        $path = $download->baseResponse->getFile()->getPathname();
        $this->assertTrue($zip->open($path));
        $name = "achats/$doc->id/original.pdf";
        $this->assertSame(self::PDF, $zip->getFromName($name));
        $this->assertSame($doc->digest, json_decode($zip->getFromName('SHA256.json'), true)[$name]);
        $this->assertStringContainsString('=SUM(3+2)', $zip->getFromName("achats/$doc->id/journal.json"));
        $zip->close();
        unlink($path);
        ProSubscription::create(['user_id' => $this->user->id, 'plan' => 'monthly', 'amount' => 9.99, 'status' => 'active',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);
        $this->patch(route('pro.einvoices.classify', $doc), $this->changes())->assertSessionHas('success');
    }

    public function test_corrupt_archives_are_never_returned(): void
    {
        $doc = $this->insert();
        $doc->update(['original' => base64_encode('changed')]);
        $this->get(route('pro.einvoices.zip', $doc))->assertRedirectToRoute('pro.einvoices.archives')->assertSessionHas('error');
    }

    public function test_finished_zip_is_checked_against_the_original_inventory_before_download(): void
    {
        $doc = $this->insert();
        $path = \App\Services\EInvoicing\InvoiceBundle::create($this->user, $doc->id);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $manifest = json_decode($zip->getFromName('SHA256.json'), true);
            $zip->addFromString("achats/$doc->id/original.pdf", 'altered');
            $zip->close();
            $this->expectException(\DomainException::class);
            $this->expectExceptionMessage('altérée');
            \App\Services\EInvoicing\InvoiceBundle::verify($path, $manifest);
        } finally {
            unlink($path);
        }
    }

    public function test_sales_bundle_contains_both_native_files_and_bails_out_on_xml_corruption(): void
    {
        $invoice = Example::invoice('sale');
        $invoice->user_id = $this->user->id;
        $invoice->client_email = 'client@example.test';
        $invoice->save();
        $doc = app(Archive::class)->member($this->user, $invoice->id, 'france', false, '0225:999999980');
        $path = \App\Services\EInvoicing\InvoiceBundle::create($this->user, $doc->id);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame($doc->xml, $zip->getFromName("ventes/$doc->id/factur-x.xml"));
        $this->assertSame($doc->bytes(), $zip->getFromName("ventes/$doc->id/original.pdf"));
        $zip->close();
        unlink($path);
        $doc->update(['xml' => 'changed']);
        $this->get(route('pro.einvoices.zip', $doc))->assertSessionHas('error');
    }

    public function test_reverse_charge_and_franchise_are_distinct_and_not_reported_as_standard_tax(): void
    {
        $invoice = Example::invoice('sale');
        $invoice->items = array_map(fn ($item) => array_merge($item, ['tax_rate' => 0]), $invoice->items);
        $invoice->tax_rate = 0;
        $invoice->tax_amount = 0;
        $invoice->total = $invoice->subtotal;
        $snapshot = $invoice->seller_snapshot;
        foreach (['franchise' => 'E', 'reverse' => 'AE'] as $regime => $code) {
            $snapshot['commercial']['vat_regime'] = $regime;
            $invoice->seller_snapshot = $snapshot;
            $invoice->vat_exemption_reason = \App\Support\CommercialIdentity::REASONS[$regime];
            $this->assertStringContainsString(">$code</ram:CategoryCode>", (new Cii)->build($invoice, 'france', '0225:999999980'));
            $this->assertFalse(Routing::diagnose($invoice, 'france')['collection']);
        }
        $invoice->client_type = 'individual';
        $this->assertSame('review', Routing::diagnose($invoice, 'france')['route']);
        $this->expectException(DomainException::class);
        (new Cii)->check($invoice);
    }

    public function test_due_dates_credits_prepaid_and_unexpected_totals(): void
    {
        $today = CarbonImmutable::parse('2026-01-01');
        $doc = $this->insert();
        foreach ([
            ['2025-12-31', '110.00', '380', 'late'], ['2026-01-08', '10.05', '380', 'soon'],
            ['2026-01-09', '120', '380', 'open'], ['2026-01-09', '0', '380', 'paid'],
            ['2026-01-09', '120', '381', 'credit'], ['2026-01-09', '0.001', '380', 'review'],
        ] as [$due, $balance, $type, $expected]) {
            $doc->metadata = ['due_date' => $due, 'balance' => $balance, 'type_code' => $type] + $doc->metadata;
            $this->assertSame($expected, PurchaseLedger::line($doc, $today)['state']);
        }
        $this->assertSame(1005, PurchaseLedger::cents('10.05'));
    }

    public function test_access_from_guide_leads_to_enterprise_screen_without_starting_trial(): void
    {
        auth()->logout();
        $this->get(route('register', ['continue' => 'e-invoicing', 'from_tool' => 'e-invoicing']))->assertOk()->assertSee('préparation de votre entreprise');
        $this->actingAs($this->user);
        $this->assertSame(route('pro.einvoices.partner.index'), DemandPublicationContinuation::destination(request(), true));
        $this->assertSame(route('feed'), DemandPublicationContinuation::destination(request()));
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Mon accès Prokejem');
        $this->assertSame('available', DocumentAccess::for($this->user)['state']);
    }

    public function test_mixed_case_and_prepayments_are_explicitly_checked(): void
    {
        $invoice = Example::invoice('sale');
        $invoice->operation_type = 'mixed';
        $this->assertFalse(Routing::diagnose($invoice, 'france')['collection']);
        $this->assertStringContainsString('Biens et services', Routing::pointsToCheck($invoice)[0]);
        $invoice->deposit_deducted = 200;
        $invoice->partial_received = 101;
        $this->expectException(DomainException::class);
        (new Cii)->check($invoice);
    }
}
