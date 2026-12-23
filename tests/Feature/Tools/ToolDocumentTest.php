<?php

namespace Tests\Feature\Tools;

use App\Models\Setting;
use App\Models\ToolDocument;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StripeCheckoutFulfillmentService;
use App\Services\ToolDocumentCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class ToolDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withCookie(ToolDocument::COOKIE, str_repeat('a', 64));
        Mail::fake();
    }

    private function fields(string $number): array
    {
        return [
            'reference' => $number, 'date' => today()->toDateString(), 'valid_until' => today()->addMonth()->toDateString(),
            'siret' => '73282932000074', 'legal_form' => 'SAS', 'capital' => 10000, 'register_city' => 'Mamoudzou',
            'territory' => 'france', 'vat_regime' => 'standard', 'tva_number' => 'FR00123456789',
            'seller_name' => 'Atelier démo', 'seller_address' => 'Rue du test',
            'client_name' => 'Exemple privé', 'client_address' => '2 rue du test',
            'subject' => 'Agencement', 'operation_type' => 'services',
            'items' => [
                ['description' => 'Pose', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10, 'tax_rate' => 20],
                ['description' => 'Matériel', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => '5.50'],
            ],
            'service_date' => '2026-12-17', 'due_date' => today()->addWeek()->toDateString(), 'payment_method' => 'virement',
            'client_type' => 'individual', 'early_payment_discount' => 'Aucun', 'payment_terms' => 'Paiement à 7 jours',
            'is_free' => 1, 'paid_at' => now()->toDateString(), 'total' => 1, 'user_id' => 12,
        ];
    }

    private function make(string $kind, string $number): ToolDocument
    {
        $response = $this->post(route('tool-documents.store', $kind), $this->fields($number))->assertStatus(303);
        $doc = ToolDocument::findOrFail(basename($response->headers->get('Location')));
        $response->assertRedirect(route('tool-documents.show', $doc));

        return $doc;
    }

    public function test_private_tools_archive_only_covers_issued_member_documents(): void
    {
        $this->make('quote', 'guest');
        $member = User::factory()->create();
        $this->actingAs($member);
        $doc = $this->make('invoice', 'member');
        ToolDocument::draft('quote', 'draft', $member->id, $this->fields('brouillon'));
        $this->artisan('documents:preserve')->assertSuccessful();
        $file = \App\Models\ProfessionalFile::sole();
        $this->assertSame('tools', $file->kind);
        $this->assertSame($doc->id, $file->source_key);
        $this->assertStringStartsWith('%PDF-', $file->bytes());
        $url = route('pro.einvoices.copies', ['tools', $doc->id]);
        $response = $this->get($url)->assertOk()->assertDownload();
        unlink($response->getFile()->getPathname());
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    }

    public function test_one_free_pdf_per_kind_and_private_immutable_preview_afterwards(): void
    {
        foreach (['quote', 'invoice'] as $kind) {
            $first = $this->make($kind, 'N-01');
            $this->assertTrue($first->is_free);
            $this->assertNull($first->user_id);
            $this->assertEquals(321.50, $first->payload['total']);
            $this->assertSame($first->id, $this->make($kind, 'N-01')->id);
            $this->assertStringNotContainsString('Exemple', DB::table('tool_documents')->find($first->id)->payload);
            $pdf = $this->get(route('tool-documents.download', $first))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->get(route('tool-documents.edit', $first))->assertForbidden();

            $locked = $this->make($kind, 'N-02');
            $this->assertFalse($locked->canDownload());
            $this->get(route('tool-documents.show', $locked))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertDontSee('id="tool-share"', false)->assertDontSee('js/tool-share.js')->assertDontSee('og:image')
                ->assertSee('APERÇU')->assertDontSee('4,99')->assertSee('7 jours gratuits sans carte')->assertDontSee(route('tool-documents.download', $locked));
            $this->get(route('tool-documents.edit', $locked))->assertOk()->assertSee('Exemple privé');
            $this->get(route('tool-documents.download', $locked).'?paid=1')->assertForbidden();
            $this->post('/outils/documents/'.$locked->id.'/payer')->assertNotFound();
        }
        $this->assertDatabaseCount('tool_documents', 4);
        $this->assertDatabaseCount('pro_quotes', 0);
        $this->assertDatabaseCount('pro_invoices', 0);
        $this->withCookie(ToolDocument::COOKIE, str_repeat('b', 64));
        $this->get(route('tool-documents.download', $first))->assertNotFound();
        $this->get(route('tool-documents.show', $locked))->assertNotFound();
        $this->get(route('tool-documents.edit', $locked))->assertNotFound();
        $this->post(route('tool-documents.continue', [$locked, 'register']))->assertNotFound();
    }

    public function test_specialised_generators_share_access_and_validate_the_selected_vat_regime(): void
    {
        $this->get(route('tools.micro-invoice'))->assertOk()
            ->assertViewHas('data', fn ($d) => $d['legal_form'] === 'micro' && $d['vat_regime'] === '');
        $this->get(route('tools.no-vat-invoice', ['territoire' => 'mayotte']))->assertOk()
            ->assertViewHas('data', fn ($d) => $d['vat_regime'] === 'local' && $d['items'][0]['tax_rate'] === 0);
        $url = route('tool-documents.store', 'invoice');
        $fields = ['tool_page' => 'no-vat-invoice'] + $this->fields('EXO-12');
        $this->post($url, $fields)->assertStatus(422)->assertSee('motif sans TVA');
        $this->post($url, ['tool_page' => 'work-quote'] + $fields)->assertStatus(422);
        $fields['vat_regime'] = 'franchise';
        $this->post($url, $fields)->assertStatus(422);
        $fields['items'][0]['tax_rate'] = $fields['items'][1]['tax_rate'] = 0;
        $this->post($url, $fields)->assertStatus(303);
        $document = ToolDocument::sole();
        $this->assertSame('no-vat-invoice', $document->toolKey());
        $this->assertTrue($document->canDownload());
        $this->assertEquals(280, $document->payload['total']);
        $this->assertNotEmpty($document->payload['vat_exemption_reason']);
        $this->assertFalse($this->make('invoice', 'INVOICE-2')->canDownload());
    }

    public function test_deposit_is_recomputed_after_discounts_per_rate_and_retains_its_basis_for_edits(): void
    {
        $url = route('tool-documents.store', 'invoice');
        $fields = ['tool_page' => 'deposit-invoice', 'deposit_percentage' => '30',
            'basis_items' => [['unit_price' => 99999]]] + $this->fields('DEV-45');
        foreach (['0', '-1', '100', '99.999'] as $bad) {
            $this->post($url, ['deposit_percentage' => $bad] + $fields)->assertStatus(422);
        }
        $this->post($url, ['reference' => ''] + $fields)->assertStatus(422);
        $this->post($url, $fields)->assertStatus(303);
        $doc = ToolDocument::sole();
        $this->assertTrue($doc->is_free);
        $this->assertEquals(84, $doc->payload['subtotal']);
        $this->assertEquals(12.45, $doc->payload['tax_amount']);
        $this->assertEquals(96.45, $doc->payload['total']);
        $this->assertEquals(100, $doc->payload['basis_items'][0]['unit_price']);
        $this->get(route('tool-documents.download', $doc))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post($url, ['reference' => 'DEV-46'] + $fields)->assertStatus(303);
        $locked = ToolDocument::where('is_free', false)->sole();
        $this->get(route('tool-documents.edit', $locked))->assertOk()->assertSee('Acompte (%)')
            ->assertViewHas('data', fn ($d) => $d['items'][0]['quantity'] == 2 && $d['items'][0]['unit_price'] == 100);
        $this->actingAs($user = User::factory()->create());
        $this->post($url, ['reference' => 'DEV-48'] + $fields)->assertStatus(303);
        $member = ToolDocument::where('user_id', $user->id)->where('is_free', true)->sole();
        $this->post(route('tool-documents.track', $member))->assertRedirect();
        $record = $user->proInvoices()->sole();
        $this->assertTrue($record->isDeposit());
        $this->assertEquals(96.45, $record->total);
    }

    public function test_only_issued_owned_quotes_prefill_a_private_invoice_and_quote_terms_are_printable(): void
    {
        $fields = ['tool_page' => 'work-quote', 'work_schedule' => 'Trois jours', 'work_waste' => 'Tri sur place',
            'previous_number' => 14] + $this->fields('CHANTIER');
        $this->post(route('tool-documents.store', 'quote'), $fields)->assertStatus(303);
        $quote = ToolDocument::sole();
        $link = route('tools.quote-to-invoice', ['devis' => $quote->id]);
        $this->get(route('tools.quote-to-invoice'))->assertOk()->assertSee($link, false);
        $this->get($link)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('id="tool-share"', false)->assertDontSee('js/tool-share.js')->assertDontSee('og:image')
            ->assertSee('data-count-view="1"', false)->assertSee($quote->payload['number'])->assertSee('Exemple privé')
            ->assertViewHas('data', fn ($d) => ! isset($d['previous_number']) && $d['items'][0]['discount_percent'] == 10);
        $invoice = ['tool_page' => 'quote-to-invoice'] + $this->fields($quote->payload['number']);
        $url = route('tool-documents.store', 'invoice');
        $this->post($url, $invoice)->assertStatus(422)->assertSee('accord du client');
        $this->post($url, ['quote_confirmed' => 1] + $invoice)->assertStatus(303);
        $this->get(route('tools.quote-to-invoice', ['devis' => ToolDocument::where('kind', 'invoice')->sole()->id]))->assertNotFound();
        $locked = $this->make('quote', 'DEV-2');
        $this->get(route('tools.quote-to-invoice', ['devis' => $locked->id]))->assertNotFound();
        $this->withCookie(ToolDocument::COOKIE, str_repeat('b', 64));
        $this->get($link)->assertNotFound();
        $this->get(route('tools.quote-to-invoice'))->assertDontSee('Exemple privé');
        $this->actingAs($user = User::factory()->create());
        $this->post(route('tool-documents.store', 'quote'), $fields)->assertStatus(303);
        $issued = ToolDocument::where('user_id', $user->id)->sole();
        $this->post(route('tool-documents.track', $issued))->assertRedirect();
        $pro = $user->proQuotes()->sole();
        $this->assertStringContainsString('Tri sur place', $pro->conditions);
        $this->assertStringContainsString('Trois jours', $pro->conditions);
        $pro->update(['status' => 'accepted']);
        $this->get(route('tools.quote-to-invoice'))->assertSee(route('pro.invoices.create', $pro->id), false);
        $this->get(route('tools.quote-to-invoice', ['devis' => $issued->id]))->assertRedirect(route('pro.invoices.create', $pro->id));
        $this->actingAs(User::factory()->create());
        $this->get(route('tools.quote-to-invoice', ['devis' => $issued->id]))->assertNotFound();
    }

    public function test_errors_keep_input_without_consuming_the_free_document(): void
    {
        $fields = $this->fields('FAC-01');
        $fields['items'][0]['tax_rate'] = 0;
        $url = route('tool-documents.store', 'invoice');
        $this->post($url, $fields)->assertStatus(422)->assertSee('exonération')->assertSee('Exemple privé');
        $fields['items'][0]['total'] = -4;
        $this->post($url, $fields)->assertStatus(422);
        $this->assertDatabaseCount('tool_document_claims', 0);
        $this->assertTrue($this->make('invoice', 'FAC-02')->is_free);
    }

    public function test_email_code_after_registration_returns_to_the_same_locked_document(): void
    {
        Setting::set('email_verification_enabled', '1');
        $this->postJson(route('tool-usage.store'), ['page' => 'create-quote', 'event' => 'view', 'mode' => 'browser'])->assertNoContent();
        $this->make('quote', 'DEV-01');
        $locked = $this->make('quote', 'DEV-02');
        $this->post(route('tool-documents.continue', [$locked, 'register']))->assertRedirect(route('register'));
        $this->get(route('register'))->assertOk()->assertSessionHas(ToolDocument::RESUME, $locked->id);
        $email = 'test.outils@example.test';
        $this->post(route('register'), [
            'account_type' => 'particulier', 'firstname' => 'Anne', 'lastname' => 'Martin',
            'email' => $email, 'country' => 'Mayotte', 'city' => 'Mamoudzou',
            'password' => 'exemple-password-2026', 'password_confirmation' => 'exemple-password-2026',
            'terms' => '1', 'website_url' => '',
        ])->assertSessionHasNoErrors()->assertRedirect(route('verification.code.show', ['email' => $email]));
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['email_verification_code' => Hash::make('123456')])->save();
        $this->assertGuest();
        $this->post(route('verification.code.verify'), ['email' => $email, 'code' => '000000']);
        $this->assertGuest();
        $this->post(route('verification.code.verify'), ['email' => $email, 'code' => '123456'])
            ->assertRedirect($locked->dashboardUrl());
        $this->get($locked->dashboardUrl())->assertOk()->assertDontSee('4,99')->assertSee('Démarrer mes 7 jours et créer le PDF')->assertSee('Exemple privé');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, $locked->refresh()->user_id);
        $this->get(route('tool-documents.show', $locked))->assertOk()->assertDontSee('4,99')->assertSee('Démarrer mes 7 jours et créer le PDF')->assertSee('Exemple privé');
        $this->get(route('tool-documents.download', $locked))->assertForbidden();
        $this->assertDatabaseCount('document_trials', 0);
        $this->post(route('tool-documents.activate', $locked))->assertRedirect($locked->dashboardUrl());
        $this->assertTrue($locked->refresh()->canDownload());
        $this->get(route('tool-documents.download', $locked))->assertOk();
        $this->assertSame($locked->id, $this->make('quote', 'DEV-02')->id);
        $this->withCookie(ToolDocument::COOKIE, str_repeat('b', 64));
        $this->assertTrue($this->make('quote', 'DEV-03')->is_free);
        $this->assertDatabaseCount('document_trials', 1);
        $this->assertDatabaseCount('transactions', 0);
        foreach (['view', 'register_start', 'register', 'resume', 'download', 'preview'] as $event) {
            $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_'.$event, 'route_name' => 'tools.audience.create-quote', 'count' => 1]);
        }
        $this->assertDatabaseHas('document_trials', ['user_id' => $user->id, 'source' => 'create-quote']);
        $this->assertTrue($this->make('invoice', 'FAC-01')->is_free);
    }

    public function test_existing_account_returns_to_preview_after_login(): void
    {
        $user = User::factory()->create(['password' => Hash::make('paiement-test-2026'), 'is_active' => true]);
        $this->postJson(route('tool-usage.store'), ['page' => 'create-invoice', 'event' => 'view', 'mode' => 'browser'])->assertNoContent();
        $this->make('invoice', 'FAC-01');
        $locked = $this->make('invoice', 'FAC-02');
        $this->post(route('tool-documents.continue', [$locked, 'login']))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'paiement-test-2026'])
            ->assertRedirect($locked->dashboardUrl());
        $this->get($locked->dashboardUrl())->assertOk()->assertDontSee('4,99')->assertSee('Démarrer mes 7 jours et créer le PDF')->assertSee('Exemple privé');
        $this->assertSame($user->id, $locked->refresh()->user_id);
        $this->get(route('tools.create-invoice'))->assertOk()->assertSee('FAC-02');
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_login', 'count' => 1]);
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_register']);
        $this->post(route('tool-documents.trial'), ['document' => $locked->id])->assertRedirect($locked->dashboardUrl());
        $this->get($locked->dashboardUrl())->assertSee('Valider et créer le PDF');
        $this->post(route('tool-documents.activate', $locked))->assertRedirect($locked->dashboardUrl());
        $this->assertTrue($locked->refresh()->canDownload());
        $this->travel(7)->days();
        $this->flushSession()->actingAs($user);
        $this->get(route('tools.create-invoice'))->assertOk()->assertSee('Lecture seule')->assertDontSee('id="commercial-form"', false);
        $this->postJson(route('tool-documents.store', 'quote'), $this->fields('expired'))->assertForbidden();
        $this->postJson(route('tool-documents.trial'))->assertForbidden();
        $this->get(route('tool-documents.download', $locked))->assertOk();
        $this->get($locked->dashboardUrl())->assertOk()->assertSee('Lecture seule')->assertDontSee('Marquer comme envoyé');
        $this->assertDatabaseCount('tool_documents', 2);
        $this->assertDatabaseCount('document_trials', 1);
        $user->proSubscriptions()->create(['plan' => 'monthly', 'amount' => 9.99, 'status' => 'active',
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addMonth()]);
        $this->assertTrue($this->make('quote', 'after')->canDownload());
        $this->travel(2)->months();
        $this->flushSession()->actingAs($user->fresh());
        $this->postJson(route('tool-documents.store', 'quote'), $this->fields('expired-again'))->assertForbidden();
    }

    public function test_header_sign_in_keeps_unfinished_lines_private_and_does_not_spend_a_credit(): void
    {
        $owner = User::factory()->create(['password' => Hash::make('only-for-this-test-1234'), 'is_active' => true]);
        $this->post(route('tool-documents.draft', ['invoice', 'login']), [
            'subject' => 'Mon chantier', 'items' => [['description' => 'Ligne à compléter']],
            'is_free' => 1, 'user_id' => 123, 'number' => 'INJECT', 'total' => 6000,
        ])->assertRedirect(route('login'));
        $draft = ToolDocument::sole();
        $this->assertTrue($draft->is_draft);
        $this->assertArrayNotHasKey('total', $draft->payload);
        $this->get(route('login'));
        $this->post(route('login'), ['email' => $owner->email, 'password' => 'only-for-this-test-1234'])
            ->assertRedirect($draft->dashboardUrl());
        $this->get($draft->dashboardUrl())->assertOk()->assertSee('Mon chantier')->assertSee('Continuer la création');
        $this->get(route('tool-documents.edit', $draft))->assertOk()->assertSee('Ligne à compléter');
        $this->get(route('tool-documents.download', $draft))->assertForbidden();
        $this->post(route('tool-documents.activate', $draft))->assertNotFound();
        $this->post(route('tool-documents.track', $draft))->assertForbidden();
        $this->assertDatabaseCount('pro_document_sequences', 0);
        $this->assertDatabaseCount('tool_document_claims', 0);
        $this->post(route('tool-documents.store', 'invoice'), ['draft_id' => $draft->id] + $this->fields('A'))
            ->assertRedirect(route('tool-documents.show', $draft));
        $this->assertTrue($draft->refresh()->is_free);
        $this->assertFalse($draft->is_draft);
        $this->assertSame($draft->id, $this->make('invoice', 'A')->id);
        $this->assertDatabaseCount('tool_documents', 1);
        $this->actingAs(User::factory()->create());
        $this->get($draft->dashboardUrl())->assertNotFound();
        $this->get(route('tool-documents.edit', $draft))->assertNotFound();
    }

    public function test_tools_and_pro_share_a_sequence_and_a_single_register_without_spending_pro_allowance(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        foreach (['invoice', 'quote'] as $kind) {
            $fields = $this->fields('Test') + ['previous_number' => 42, 'tax_rate' => 20];
            $fields['number'] = 'FAUX';
            $this->post(route('tool-documents.store', $kind), $fields)->assertStatus(303);
            $tool = ToolDocument::where('kind', $kind)->sole();
            $this->assertStringEndsWith('-0043', $tool->payload['number']);
            $this->get($tool->dashboardUrl())->assertOk()->assertSee('Marquer comme envoyé');
            $this->post(route('tool-documents.track', $tool))->assertRedirect();
            $this->post(route('tool-documents.track', $tool))->assertRedirect();
            $register = $kind === 'quote' ? $owner->proQuotes() : $owner->proInvoices();
            $this->assertSame('sent', $register->sole()->status);
            $this->assertSame(0, app(\App\Services\CommercialDocumentAllowance::class)->used($owner, $kind));
            $locked = $this->make($kind, 'Test bis');
            $this->assertStringEndsWith('-0044', $locked->payload['number']);
            $this->assertTrue($locked->canDownload());
            $prefix = 'pro.'.$kind.'s.';
            $this->post(route($prefix.'store'), $fields)->assertSessionHasNoErrors();
            $draft = $register->where('status', 'draft')->sole();
            $this->get(route($prefix.'edit', $draft))->assertOk()->assertSee('73282932000074');
            $this->put(route($prefix.'status', $draft), ['status' => 'sent'])->assertSessionHasNoErrors();
            $this->assertStringEndsWith('-0045', $draft->fresh()->{$kind.'_number'});
            $this->assertSame('SAS', $draft->fresh()->seller_snapshot['commercial']['legal_form']);
            $this->get(route($prefix.'download', $draft))->assertOk();
            $this->assertEquals(45, \App\Support\ProDocumentNumber::last($owner->id, $kind));
        }
        $this->get(route('pro.dashboard'))->assertOk()->assertSee('À encaisser')->assertSee($locked->payload['number'])->assertSee($locked->dashboardUrl(), false);
    }

    public function test_local_vat_identity_and_payment_requirements_on_both_editors(): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo('2026-12-17 10:00:00');
        $fields = $this->fields('Mayotte');
        $fields['territory'] = 'mayotte';
        $fields['vat_regime'] = 'local';
        $fields['client_type'] = 'business';
        $fields['client_registration_number'] = '732829320';
        $fields['late_penalty_rate'] = 12;
        $fields['tax_rate'] = 20;
        $url = route('tool-documents.store', 'invoice');
        $this->post($url, $fields)->assertStatus(422)->assertSee('0 %');
        $this->post(route('pro.invoices.store'), $fields)->assertSessionHasErrors('vat_regime');
        foreach (['siret', 'capital', 'register_city', 'client_registration_number', 'late_penalty_rate'] as $key) {
            $this->post($url, [$key => null] + $fields)->assertStatus(422);
            $this->post(route('pro.invoices.store'), [$key => null] + $fields)->assertSessionHasErrors($key);
        }
        $fields['items'][0]['tax_rate'] = $fields['items'][1]['tax_rate'] = $fields['tax_rate'] = 0;
        $fields['seller_billing_address'] = 'Bureau central';
        $fields['client_billing_address'] = 'Service comptabilité';
        $this->post($url, $fields)->assertStatus(303);
        $doc = ToolDocument::sole();
        $this->assertStringContainsString('294', $doc->payload['vat_exemption_reason']);
        $this->assertEquals(0, $doc->payload['tax_amount']);
        $this->post(route('tool-documents.track', $doc))->assertRedirect();
        $invoice = \App\Models\ProInvoice::sole();
        $view = view('pro.invoice-pdf', ['invoice' => $invoice, 'user' => auth()->user()])->render();
        foreach (['294', 'SIREN', 'Bureau central', 'Service comptabilité', 'trois fois', '40 €'] as $term) {
            $this->assertStringContainsString($term, $view);
        }
    }

    public function test_issued_guest_number_survives_login_and_only_seeds_a_new_series(): void
    {
        $user = User::factory()->create();
        $fields = $this->fields('Initial') + ['previous_number' => 42];
        $this->post(route('tool-documents.store', 'invoice'), $fields)->assertStatus(303);
        $guest = ToolDocument::sole();
        $number = $guest->payload['number'];
        $this->assertStringEndsWith('-0043', $number);
        $this->actingAs($user)->post(route('tool-documents.continue', [$guest, 'login']))->assertRedirect($guest->dashboardUrl());
        $this->assertSame($number, $guest->refresh()->payload['number']);
        $this->post(route('tool-documents.store', 'invoice'), $fields)->assertRedirect(route('tool-documents.show', $guest));
        $next = $this->make('invoice', 'Après connexion');
        $this->assertStringEndsWith('-0044', $next->payload['number']);
        \App\Support\ProDocumentNumber::adoptGuest($user->id, 'invoice', str_replace('-0043', '-0099', $number));
        $this->assertSame(44, \App\Support\ProDocumentNumber::last($user->id, 'invoice'));
    }

    public function test_registration_payment_terms_and_semester_changes_are_checked_before_issue(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->assertSame(8.25, \App\Support\CommercialIdentity::penaltyFloor());
        $url = route('tool-documents.store', 'invoice');
        $fields = $this->fields('Contrôles');
        $fields['client_type'] = 'business';
        $fields['client_registration_number'] = '552100554';
        $fields['late_penalty_rate'] = 8.25;
        foreach (['siret' => '73282932000075', 'client_registration_number' => '552100553',
            'late_penalty_rate' => 8.24, 'payment_terms' => 'Paiement comptant'] as $name => $bad) {
            $this->post($url, [$name => $bad] + $fields)->assertStatus(422);
        }
        $this->assertDatabaseCount('tool_documents', 0);
        $this->actingAs(User::factory()->create());
        $this->post(route('pro.invoices.store'), $fields)->assertSessionHasNoErrors();
        $draft = \App\Models\ProInvoice::sole();
        $this->travelTo('2027-01-02 10:00:00');
        $this->flushSession()->actingAs(User::sole());
        config(['commercial.legal_interest.2027-S1' => null]);
        $this->assertNull(\App\Support\CommercialIdentity::penaltyFloor());
        $draft->update(['due_date' => today()->addWeek()]);
        $this->put(route('pro.invoices.status', $draft), ['status' => 'sent'])->assertSessionHasErrors('late_penalty_rate');
        $this->assertNull($draft->refresh()->finalized_at);
        $fields['due_date'] = today()->addWeek()->toDateString();
        $this->post($url, ['late_penalty_rate' => '0.01'] + $fields)->assertStatus(422);
        unset($fields['late_penalty_rate']);
        $this->post($url, ['foreign_register' => '1', 'client_registration_number' => 'BE-TEST'] + $fields)->assertStatus(303);
        $this->post(route('tool-documents.track', ToolDocument::sole()))->assertRedirect();
        $invoice = \App\Models\ProInvoice::where('status', 'sent')->sole();
        $html = view('pro.invoice-pdf', ['invoice' => $invoice, 'user' => auth()->user()])->render();
        $this->assertStringContainsString('trois fois le taux d’intérêt légal', $html);
        $this->assertStringNotContainsString('0,01 %', $html);
    }

    public function test_expired_member_can_only_settle_or_correct_existing_invoices(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $quote = $this->make('quote', 'Devis');
        $this->post(route('tool-documents.track', $quote));
        $tool = $this->make('invoice', 'Facture');
        $this->post(route('pro.invoices.store'), $this->fields('Brouillon'))->assertSessionHasNoErrors();
        $draft = $owner->proInvoices()->sole();
        $this->travel(8)->days();
        $this->flushSession()->actingAs($owner);
        $this->get(route('pro.invoices.create'))->assertRedirect();
        $payment = ['status' => 'paid', 'payment_method' => 'virement'];
        $this->putJson(route('pro.invoices.status', $draft), $payment)->assertForbidden();
        $this->post(route('tool-documents.track', $tool))->assertRedirect();
        $issued = $owner->proInvoices()->where('status', 'sent')->sole();
        $this->assertSame($owner->proQuotes()->sole()->pro_client_id, $issued->pro_client_id);
        $this->assertTrue($issued->client->invoices->contains($issued));
        $this->assertSame(1, $issued->client->quotes()->count());
        $this->get(route('pro.invoices.show', $issued))->assertOk()->assertSee('Marquer payée')->assertSee('Émettre l’avoir');
        $this->putJson(route('pro.invoices.status', $issued), ['status' => 'overdue'])->assertForbidden();
        $this->put(route('pro.invoices.status', $issued), $payment)->assertSessionHas('success');
        $this->assertSame('paid', $issued->refresh()->status);
        $this->putJson(route('pro.invoices.status', $issued), $payment)->assertForbidden();
        $credit = ['confirm' => '1', 'reason' => 'Correction', 'scope' => 'partial', 'amount_ht' => '10'];
        $this->postJson(route('pro.invoices.credit-note', $draft), $credit)->assertForbidden();
        $this->post(route('pro.invoices.credit-note', $issued), $credit)->assertSessionHas('success');
        $this->assertTrue($issued->refresh()->credited_total > 0);
        $this->assertTrue(\App\Services\DocumentAccess::for($owner)['readonly']);
        $this->get(route('pro.invoices.download', $issued))->assertOk();
        $this->assertNull($draft->refresh()->finalized_at);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_quote_shows_the_same_discounted_mixed_vat_deposit_as_the_deposit_invoice(): void
    {
        $owner = User::factory()->create();
        $fields = $this->fields('Acompte') + ['deposit_percentage' => '30'];
        $this->actingAs($owner)->post(route('tool-documents.store', 'quote'), $fields)->assertStatus(303);
        $this->post(route('tool-documents.track', ToolDocument::sole()))->assertRedirect();
        $quote = $owner->proQuotes()->sole();
        $quote->update(['status' => 'accepted', 'accepted_at' => now()]);
        $invoice = app(\App\Services\InvoiceAdjustments::class)->draftDepositInvoice($owner, $quote);
        $this->assertSame(96.45, $quote->depositTotal());
        $this->assertSame($quote->depositTotal(), (float) $invoice->total);
        $html = view('pro.quote-pdf', ['quote' => $quote, 'user' => $owner])->render();
        $this->assertStringContainsString('96,45 € TTC', $html);
        $this->assertStringContainsString('225,05 € TTC', $html);
    }

    public function test_search_by_name_filters_closed_companies_and_invalid_registrations(): void
    {
        $company = ['siren' => '732829320', 'nom_complet' => 'Atelier Test', 'etat_administratif' => 'A',
            'siege' => ['siret' => '73282932000074', 'adresse' => 'Rue Test', 'etat_administratif' => 'A']];
        \Illuminate\Support\Facades\Http::fake(['recherche-entreprises.api.gouv.fr/*' => \Illuminate\Support\Facades\Http::response([
            'results' => [$company, ['siren' => '000000000'] + $company, ['etat_administratif' => 'C'] + $company],
        ])]);
        $this->getJson(route('tool-documents.companies', ['name' => 'Atelier']))
            ->assertExactJson(['companies' => [['name' => 'Atelier Test', 'address' => 'Rue Test', 'id' => '732829320']]]);
    }

    public function test_company_name_search_cannot_exhaust_the_registration_lookup_limit(): void
    {
        \Illuminate\Support\Facades\Http::fake(['recherche-entreprises.api.gouv.fr/*' => \Illuminate\Support\Facades\Http::response([
            'results' => [],
        ])]);
        $name = route('tool-documents.companies', ['name' => 'Atelier']);
        for ($i = 0; $i < 10; $i++) {
            $this->getJson($name)->assertOk();
        }
        $this->getJson($name)->assertStatus(429);
        $this->getJson(route('tool-documents.company', '73282932000074'))->assertOk();
    }

    public function test_search_returns_only_the_requested_active_establishment(): void
    {
        \Illuminate\Support\Facades\Http::fake(['recherche-entreprises.api.gouv.fr/*' => \Illuminate\Support\Facades\Http::response([
            'results' => [['siren' => '732829320', 'nom_complet' => 'Atelier Test', 'etat_administratif' => 'A',
                'siege' => ['siret' => '73282932000074', 'adresse' => 'Rue Test', 'etat_administratif' => 'A']]],
        ])]);
        $this->getJson(route('tool-documents.company', '73282932000074'))->assertExactJson(['company' => [
            'name' => 'Atelier Test', 'address' => 'Rue Test',
        ]]);
        $this->getJson(route('tool-documents.company', '12345678909999'))->assertExactJson(['company' => null]);
    }

    public function test_discovery_login_reaches_the_dashboard_and_consumes_the_continuation(): void
    {
        $owner = User::factory()->create(['password' => Hash::make('only-for-this-test-1234'), 'is_active' => true]);
        $this->get(route('login', ['continue' => 'documents']))->assertOk()->assertSee('tableau de bord pro');
        $this->post(route('login'), ['email' => $owner->email, 'password' => 'only-for-this-test-1234'])
            ->assertRedirect(route('pro.dashboard'))->assertSessionMissing(ToolDocument::RESUME);
        $this->get(route('pro.dashboard'))->assertOk()->assertSee('Nouveau devis')->assertSee('Nouvelle facture');
    }

    public function test_paid_and_pending_totals_use_net_amounts_and_exclude_other_accounts_and_pdf_purchases(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        foreach (['paid', 'sent', 'overdue'] as $index => $status) {
            $owner->proInvoices()->create([
                'invoice_number' => 'TEST-'.$index, 'client_name' => 'Client '.$index, 'subject' => 'Travaux',
                'items' => [], 'total' => 100 + $index * 50, 'status' => $status,
                'paid_at' => $status === 'paid' ? today() : null, 'credited_total' => 10, 'deposit_deducted' => 5,
                'due_date' => $status === 'overdue' ? today()->subDay() : today(),
            ]);
        }
        $this->make('invoice', 'Test hors suivi');
        $this->get(route('pro.dashboard'))->assertOk()
            ->assertViewHas('trend', fn ($trend) => $trend->count() === 6 && $trend->last()['amount'] === 85.0)
            ->assertViewHas('outstanding', fn ($stats) => (float) $stats->amount === 320.0)
            ->assertViewHas('overdue', fn ($stats) => $stats->qty == 1 && (float) $stats->amount === 185.0);
        $this->actingAs(User::factory()->create())->get(route('pro.dashboard'))->assertOk()
            ->assertViewHas('outstanding', fn ($stats) => (float) $stats->amount === 0.0)->assertDontSee('Test hors suivi');
    }

    // Earlier payment suites alias Stripe\Checkout\Session. The signed payload needs the real SDK class.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_signed_webhook_unlocks_the_pdf_even_if_the_buyer_closes_the_checkout_tab(): void
    {
        $user = User::factory()->create();
        $this->make('quote', 'DEV-01');
        $doc = $this->make('quote', 'DEV-02');
        $this->actingAs($user);
        $doc->user_id = $user->id;
        $doc->forceFill(['stripe_session_id' => 'cs_test_webhook'])->save();
        config(['services.stripe.webhook_secret' => 'whsec_local_fixture']);
        $body = json_encode([
            'id' => 'evt_document', 'object' => 'event', 'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => $doc->stripe_session_id, 'object' => 'checkout.session', 'mode' => 'payment',
                'status' => 'complete', 'payment_status' => 'paid', 'client_reference_id' => $doc->id,
                'currency' => 'eur', 'amount_total' => 499,
                'metadata' => ['type' => ToolDocumentCheckout::TYPE, 'document_id' => $doc->id, 'user_id' => (string) $user->id],
            ]],
        ], JSON_THROW_ON_ERROR);
        $time = time();
        $signature = hash_hmac('sha256', $time.'.'.$body, 'whsec_local_fixture');
        $send = fn ($hash) => $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$hash}",
        ], $body);
        $send('bad')->assertStatus(400);
        $this->assertFalse($doc->refresh()->canDownload());
        $send($signature)->assertOk()->assertJson(['result' => 'processed']);
        $this->assertTrue($doc->refresh()->canDownload());
        $send($signature)->assertOk()->assertJson(['result' => 'duplicate']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_legacy_checkout_is_bound_to_one_document_and_only_the_correct_verified_payment_unlocks_it(): void
    {
        $checkout = new class extends ToolDocumentCheckout {
            public object $session;

            protected function retrieveSession(string $id): object
            {
                return $this->session;
            }
        };
        $this->app->instance(ToolDocumentCheckout::class, $checkout);
        $user = User::factory()->create();
        $this->make('invoice', 'FAC-01');
        $locked = $this->make('invoice', 'FAC-02');
        $this->actingAs($user);
        $locked->forceFill(['user_id' => $user->id, 'stripe_session_id' => 'cs_test_document'])->save();
        $this->make('invoice', 'MEMBER-01');
        $return = route('tool-documents.success', $locked);
        $show = route('tool-documents.show', $locked);
        $session = $checkout->session = (object) [
            'id' => $locked->stripe_session_id, 'mode' => 'payment', 'status' => 'open',
            'payment_status' => 'unpaid', 'client_reference_id' => $locked->id,
            'currency' => 'eur', 'amount_total' => 499,
            'metadata' => ['type' => ToolDocumentCheckout::TYPE, 'document_id' => $locked->id, 'user_id' => (string) $user->id],
        ];
        $this->get($return.'?session_id='.$session->id)->assertRedirect($show);
        $this->assertFalse($locked->refresh()->canDownload());
        $session->status = 'complete';
        $session->payment_status = 'paid';
        $fulfillment = app(StripeCheckoutFulfillmentService::class);
        foreach (['amount_total' => 1, 'currency' => 'usd', 'client_reference_id' => 'wrong', 'id' => 'cs_wrong',
            'metadata' => array_merge($session->metadata, ['user_id' => '999'])] as $key => $value) {
            $this->assertSame('ignored', $fulfillment->fulfill([$key => $value] + (array) $session));
        }
        $this->get($return.'?session_id=cs_wrong')->assertRedirect($show);
        $this->assertFalse($locked->refresh()->canDownload());
        $this->get($return.'?session_id='.$session->id)->assertRedirect($show);
        $this->assertTrue($locked->refresh()->canDownload());
        $this->assertSame('processed', $fulfillment->fulfill($session));
        $this->assertStringEndsWith('-0002', $locked->fresh()->payload['number']);
        $this->assertEquals(2, \App\Support\ProDocumentNumber::last($user->id, 'invoice'));
        $this->assertSame(1, Transaction::where('stripe_session_id', $session->id)->count());
        $this->get(route('tool-documents.download', $locked))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue($this->make('invoice', 'FAC-03')->canDownload());
        $this->actingAs(User::factory()->create());
        $this->get(route('tool-documents.download', $locked))->assertNotFound();
        $this->get($return.'?session_id='.$session->id)->assertNotFound();
    }
}
