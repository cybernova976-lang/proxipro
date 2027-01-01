<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\ProSubscription;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\DraftReadiness;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerSync;
use App\Services\EInvoicing\Archive;
use App\Support\DocumentTotals;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class ProfessionalLaunchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private ProInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        // The fixed 12% draft below uses the rate seeded for 2026 H2.
        $this->travelTo('2026-12-17 10:00:00');
        Http::preventStrayRequests();
        Mail::fake();
        config(['einvoicing.partner' => ['pilot_ids' => [], 'client_id' => 'fake-app', 'secret' => 'test-only',
            'send' => false, 'receive' => false, 'report' => false, 'reply' => false, 'auto_sync' => false]]);
        $this->withoutExceptionHandling([\Illuminate\Validation\ValidationException::class, \Symfony\Component\HttpKernel\Exception\HttpException::class, \Illuminate\Database\Eloquent\ModelNotFoundException::class]);
        config(['einvoicing.partner.send' => false, 'einvoicing.partner.pilot_ids' => [], 'mail.default' => 'array']);
        $invoice = Example::invoice('sale');
        $this->owner = User::factory()->completeForVerification()->create([
            'account_type' => 'professionnel', 'siret' => $invoice->seller_snapshot['siret'],
            'is_active' => true, 'user_type' => 'professionnel', 'is_service_provider' => true,
            'company_name' => 'Atelier Fictif', 'business_type' => 'entreprise', 'identity_verified' => true,
            'pro_terms_accepted_at' => now(), 'pro_terms_version' => config('legal.pro_terms_version'), 'email_verified_at' => now(),
        ]);
        ProSubscription::create(['user_id' => $this->owner->id, 'plan' => 'monthly', 'amount' => 9.99,
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);
        $this->actingAs($this->owner);
        $invoice->user_id = $this->owner->id;
        $seller = $invoice->seller_snapshot;
        $seller['commercial']['register_city'] = 'Paris';
        $invoice->seller_snapshot = $seller;
        $invoice->status = 'draft';
        $invoice->finalized_at = null;
        $invoice->late_penalty_rate = 12;
        $invoice->client_email = 'client@example.test';
        $invoice->save();
        $this->invoice = $invoice;
    }

    public function test_self_check_needs_explicit_enablement_and_never_grants_exchanges(): void
    {
        $url = route('pro.einvoices.partner.application');
        $choice = ['choice' => 'self', 'goal' => 'both', 'platform' => 'none'];
        $this->post($url, $choice)->assertSessionHas('error');
        Http::assertNothingSent();
        ApprovedPilot::subscriber($this->owner);
        config(['einvoicing.partner.self_service' => true]);
        $this->post($url, ['platform'=>'existing'] + $choice)->assertSessionHas('error');
        Http::fake(['recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
            'siren' => '999999998', 'nom_complet' => 'Atelier Fictif', 'nature_juridique' => '5710',
            'etat_administratif' => 'A', 'siege' => ['siret' => $this->owner->siret, 'etat_administratif' => 'A'],
        ]]])]);
        $this->post($url, ['choice' => 'lookup'])->assertSessionHas('success');
        $this->assertDatabaseCount('einvoice_admissions', 0);
        $this->post($url, $choice)->assertSessionHas('success');
        $this->post($url, $choice)->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_admissions', 1);
        $this->assertDatabaseCount('einvoice_grants', 0);
        $this->assertTrue(PartnerAccess::verificationOnly($this->owner));
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Envoi réel fermé');
        Http::assertSentCount(2);
    }

    public function test_ambiguous_company_is_assisted_but_never_auto_selected(): void
    {
        $other = User::factory()->create(['siret' => $this->owner->siret, 'account_type' => 'professionnel'])->refresh();
        Http::fake(['recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
            'siren' => '999999998', 'nom_complet' => 'Atelier Fictif', 'nature_juridique' => '5710',
            'etat_administratif' => 'A', 'siege' => ['siret' => $this->owner->siret, 'etat_administratif' => 'A'],
        ]]])]);
        $url = route('pro.einvoices.partner.application');
        $this->post($url, ['choice' => 'lookup'])->assertSessionHas('error');
        $this->post($url, ['choice'=>'apply','platform'=>'existing'])->assertSessionHas('success');
        $this->assertDatabaseHas('einvoice_onboardings', ['user_id'=>$this->owner->id, 'assistance'=>true]);
        $this->assertDatabaseCount('einvoice_admissions', 0);
        $this->assertSame($other->role, $other->fresh()->role);
    }

    public function test_strict_check_is_repeated_before_numbering_and_email(): void
    {
        $args = ['destination'=>'france', 'operation'=>'france'];
        $this->get(route('pro.invoices.show', [$this->invoice]+$args))->assertOk()->assertSee('XML généré en mémoire');
        $this->invoice->update(['total'=>999]);
        $this->get(route('pro.invoices.show', [$this->invoice]+$args))->assertOk()->assertSee('À corriger avant émission');
        $this->put(route('pro.invoices.status', $this->invoice), $args+['status'=>'finalize','require_facturx'=>1])->assertSessionHasErrors('facturx');
        $this->post(route('pro.invoices.sendEmail', $this->invoice), $args+['email'=>'nobody@example.test','require_facturx'=>1])->assertSessionHasErrors('facturx');
        $this->put(route('pro.invoices.status', $this->invoice), $args+['status'=>'paid','payment_method'=>'carte','require_facturx'=>1])->assertSessionHasErrors('facturx');
        $this->assertNull($this->invoice->fresh()->finalized_at);
        $this->assertDatabaseCount('pro_document_sequences', 0);
        $this->assertDatabaseCount('electronic_documents', 0);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public static function businesses(): array
    {
        return [
            'Plombier' => ['Installation de sanitaires', 'mixed', 'invoice', [10,20]],
            'Consultante' => ['Audit', 'services', 'invoice', [20]],
            'Photographe' => ['Portrait particulier', 'services', 'consumer', [20]],
            'Épicerie' => ['Produits alimentaires', 'goods', 'consumer', [5.5,20]],
            'Électricien' => ['Installation municipale', 'services', 'public', [20]],
            'Graphiste' => ['Identité visuelle', 'services', 'invoice', [0]],
            'Menuisier' => ['Fabrication sur mesure', 'goods', 'invoice', [20], 'deposit'],
            'Paysagiste' => ['Entretien annuel', 'services', 'invoice', [20], 'partial'],
            'Traductrice' => ['Traduction à l’étranger', 'services', 'international', [20]],
            'Traiteur' => ['Buffet et service', 'mixed', 'consumer', [10,20]],
        ];
    }

    #[DataProvider('businesses')]
    public function test_professions_without_dispatch(string $title, string $kind, string $circuit, array $rates, string $mode = ''): void
    {
        $inv = $this->invoice;
        $inv->operation_type = $kind;
        $inv->subject = $title;
        if ($circuit === 'consumer') {
            $inv->client_type = 'individual';
            $inv->client_registration_number = $inv->client_vat_number = $inv->client_company = null;
        }
        if ($rates === [0]) {
            $seller = $inv->seller_snapshot;
            $seller['commercial']['vat_regime'] = 'franchise';
            $inv->seller_snapshot = $seller;
            $inv->vat_exemption_reason = 'TVA non applicable, article 293 B du CGI';
        }
        if ($mode === 'deposit') {
            $inv->kind = 'deposit';
        }
        if ($mode === 'partial') {
            $inv->partial_received = 30;
        }
        $inv->tax_rate = $rates[0];
        $totals = DocumentTotals::compute(array_map(fn ($rate) => ['description'=>$title, 'quantity'=>1, 'unit_price'=>100, 'tax_rate'=>$rate], $rates), $rates[0]);
        $inv->fill($totals);
        $check = DraftReadiness::inspect($inv, ['destination'=>$circuit === 'international' ? 'other' : 'france',
            'operation'=>'france', 'public'=>$circuit === 'public' ? '1' : '0']);
        $this->assertSame($circuit, $check['route']['route']);
        $this->assertCount(count($rates), $check['rates']);
        $this->assertSame([], $check['errors']);
        $this->assertSame($circuit === 'invoice', $check['strict']);
        $this->assertEquals($totals['total'] - ($mode === 'partial' ? 30 : 0), $check['due']);
        $this->assertSame('draft', $inv->status);
        $this->assertDatabaseCount('electronic_documents', 0);
        Http::assertNothingSent();
    }

    private function purchase(string $name, string $state, array $entry = []): Document
    {
        $doc = app(Archive::class)->purchase($this->owner, [
            'counterparty'=>$name, 'number'=>'A-'.$name, 'currency'=>'EUR', 'total'=>'80.00', 'expense'=>$entry,
        ], '%PDF-1.7 '.$name.' %%EOF');
        $doc->update(['state'=>$state]);

        return $doc;
    }

    public function test_folders_financial_summary_and_internal_resolution_stay_separate(): void
    {
        $this->purchase('Café Sud', 'manual', ['due'=>today()->subDays(3)->toDateString()]);
        $this->purchase('Nord', 'manual', ['paid'=>today()->toDateString()]);
        $doc = $this->purchase('Est', 'fr:210');
        $this->purchase('Ouest', 'fr:207');
        $this->get(route('pro.dashboard'))->assertOk()->assertSee('Sous 7 jours et en retard')->assertSee('1 en retard');
        foreach (['late'=>'Café Sud','paid'=>'Nord','refused'=>'Est','dispute'=>'Ouest','pay'=>'Café Sud'] as $folder=>$company) {
            $page = $this->get(route('pro.einvoices.index', ['tab'=>'inbox', 'folder'=>$folder]));
            $page->assertOk()->assertSee('A-'.$company);
            if ($company !== 'Est') {
                $page->assertDontSee('A-Est');
            }
        }
        $this->get(route('pro.einvoices.index',['tab'=>'inbox','q'=>'cafe']))->assertSee('A-Café Sud')->assertDontSee('A-Nord');
        $data = ['action'=>'done', 'note'=>'Note privée test', 'previous'=>0, 'state'=>'fr:210'];
        $url = route('pro.einvoices.follow', $doc);
        $this->post($url,$data)->assertSessionHas('success');
        $this->post($url,$data)->assertSessionHasErrors('action');
        $this->assertNotSame($data['note'], DB::table('einvoice_followups')->value('note'));
        $this->assertSame('fr:210', $doc->fresh()->state);
        $this->get(route('pro.einvoices.show',$doc))->assertOk()->assertSee($data['note']);
        $this->actingAs(User::factory()->create())->post($url,$data)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_multi_rate_receipts_are_reconciled_without_guessing_a_split_after_a_credit(): void
    {
        $invoice = $this->invoice;
        $totals = DocumentTotals::compute([
            ['description'=>'Vente', 'quantity'=>1, 'unit_price'=>100, 'tax_rate'=>20],
            ['description'=>'Pose', 'quantity'=>1, 'unit_price'=>100, 'tax_rate'=>10],
        ], 20);
        $invoice->fill($totals + ['status'=>'sent','finalized_at'=>now()])->save();
        \App\Services\InvoiceReceipts::record($invoice, ['payment_method'=>'carte', 'amount'=>40, 'parts'=>[15,25]]);
        $check = DraftReadiness::inspect($invoice->fresh(), []);
        $this->assertSame(19000, array_sum($check['remaining']));
        $this->assertSame(190.0, $check['due']);
        $invoice->update(['credited_total'=>20]);
        $check = DraftReadiness::inspect($invoice->fresh(), []);
        $this->assertSame([], $check['remaining']);
        $this->assertSame(170.0, $check['due']);
        Http::assertNothingSent();
    }

    public function test_no_plan_silently_opens_transmission(): void
    {
        $card = fn () => view('pro.einvoices.offer', ['fxKey' => 'monthly'])->render();
        $this->assertStringContainsString('Échanges via SUPER PDP non inclus', $card());
        ApprovedPilot::subscriber($this->owner);
        $this->assertStringContainsString('Envoi fermé', $card());
        $this->assertStringContainsString('Réception fermée', $card());
        $this->assertDatabaseCount('einvoice_grants', 0);
        Http::assertNothingSent();
    }

    public function test_notifications_ignore_replays_previous_status_and_simulations(): void
    {
        $doc = $this->purchase('Test', 'fr:201');
        $doc->update(['direction'=>'out','remote_id'=>88]);
        foreach ([24,24,25,19] as $i) {
            PartnerSync::record($doc,['id'=>$i,'invoice_id'=>88,'status_code'=>$i === 19 ? 'fr:203' : 'fr:205']);
        }
        $doc->update(['scope'=>'demo']);
        PartnerSync::record($doc,['id'=>26,'invoice_id'=>88,'status_code'=>'fr:210']);
        $this->assertSame(1,$this->owner->notifications()->count());
        $this->assertStringContainsString('Approuvée', $this->owner->notifications()->first()->data['title']);
    }

    public function test_catalog_and_client_preview_is_private_and_deduplicated(): void
    {
        $this->get(route('pro.einvoices.transfer'))->assertOk()->assertSee('Reprendre mon activité');
        foreach (['clients'=>"nom;email;telephone;adresse;ville;entreprise\n=Exemple;test@example.test;+33123456789;;;",
            'catalog'=>"description;prix_ht;tva\nCâblage;13,20;20"] as $type => $csv) {
            $table = $type === 'catalog' ? 'pro_catalog_items' : 'pro_clients';
            $csv .= "\n".explode("\n",$csv)[1];
            $view = $this->post(route('pro.einvoices.preview'),['type'=>$type,'csv'=>UploadedFile::fake()->createWithContent('data.csv',"\xEF\xBB\xBF".$csv)]);
            $view->assertOk()->assertSee('1 à ajouter')->assertSee('1 doublon');
            $this->assertDatabaseCount($table,0);
            $payload = ['token'=>$view->viewData('token')];
            $this->actingAs(User::factory()->create(['account_type'=>'professionnel']))->post(route('pro.einvoices.import'),$payload)->assertSessionHasErrors('csv');
            $this->actingAs($this->owner)->post(route('pro.einvoices.import'),$payload)->assertSessionHas('success');
            $this->post(route('pro.einvoices.import'),$payload)->assertSessionHasErrors('csv');
            $this->assertDatabaseCount($table,1);
            $content = $this->get(route('pro.einvoices.export',$type))->assertOk()->streamedContent();
            $this->assertStringContainsString($type === 'catalog' ? 'Câblage' : "'=Exemple", $content);
        }
        $this->get(route('pro.invoices.edit',$this->invoice))->assertOk()->assertSee('Câblage');
        $this->post(route('pro.einvoices.preview'),['type'=>'catalog','csv'=>UploadedFile::fake()->createWithContent('bad.csv',"description;prix_ht;tva\nBad;-1;150")])->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('pro_catalog_items',1);
        Http::assertNothingSent();
    }

    public function test_historical_pdf_cannot_be_issued_or_read_by_other_users(): void
    {
        $file = "%PDF-1.7\nprivate content\n%%EOF";
        $upload = fn () => ['pdf'=>UploadedFile::fake()->createWithContent('old.pdf',$file),'label'=>'Ancienne 123'];
        $this->post(route('pro.einvoices.legacy'), $upload())->assertSessionHas('success');
        $this->post(route('pro.einvoices.legacy'), $upload())->assertSessionHasErrors('pdf');
        $id = DB::table('pro_legacy_files')->value('id');
        $this->assertStringNotContainsString('private content',DB::table('pro_legacy_files')->value('content'));
        $this->get(route('pro.einvoices.legacyFile',$id))->assertContent($file);
        $this->actingAs(User::factory()->create(['account_type'=>'professionnel']))->get(route('pro.einvoices.legacyFile',$id))->assertNotFound();
        $this->assertDatabaseCount('electronic_documents',0);
        $this->assertDatabaseCount('pro_document_sequences',0);
        Http::assertNothingSent();
    }
}
