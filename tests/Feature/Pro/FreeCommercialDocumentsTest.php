<?php

namespace Tests\Feature\Pro;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ProSubscription;
use App\Models\User;
use App\Services\CommercialDocumentAllowance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FreeCommercialDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_shared_trial_allows_more_than_two_documents_and_expires_at_seven_days(): void
    {
        $this->freezeSecond();
        $member = $this->privateMember();
        $this->actingAs($member)->get(route('pro.quotes'))->assertOk()
            ->assertSee('7 jours gratuits sans carte')->assertSee(route('pro.quotes.create'), false);
        $this->get(route('pro.quotes.create'))->assertOk()
            ->assertSee('Indiquez le SIRET de votre établissement avant l’émission.');
        $this->assertDatabaseCount('document_trials', 0);
        $start = now();
        foreach (range(1, 3) as $i) {
            $this->post(route('pro.quotes.store'), $this->quotePayload())->assertRedirect(route('pro.quotes'));
            $this->post(route('pro.invoices.store'), $this->invoicePayload())->assertRedirect(route('pro.invoices'));
        }
        $this->assertDatabaseCount('document_trials', 1);
        $this->travelTo($start->copy()->addDays(7)->subSecond());
        $this->flushSession()->actingAs($member);
        $this->get(route('pro.invoices'))->assertOk()->assertSee('Essai en cours');
        $this->post(route('tool-documents.trial'))->assertRedirect();
        $this->travel(1)->second();
        foreach (['quotes', 'invoices'] as $type) {
            $route = 'pro.'.$type;
            $this->get(route($route))->assertOk()->assertSee('Lecture seule')->assertDontSee('data-doc-allowance-premium', false);
            $this->get(route($route.'.create'))->assertRedirect(route('pro.dashboard'))->assertSessionHas('warning');
            $this->post(route($route.'.store'), $this->quotePayload())->assertRedirect(route('pro.dashboard'));
        }
        $quote = ProQuote::first();
        $this->post(route('pro.quotes.duplicate', $quote))->assertRedirect(route('pro.dashboard'));
        $this->get(route('pro.quotes.show', $quote))->assertOk()->assertSee('Lecture seule');
        $this->get(route('pro.quotes.download', $quote))->assertForbidden();
        $this->assertDatabaseCount('pro_quotes', 3);
        $this->assertDatabaseCount('pro_invoices', 3);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_free_documents_are_issued_and_downloaded_with_the_supplied_registration_number(): void
    {
        Mail::fake();
        $member = $this->privateMember();
        $this->actingAs($member)->post(route('pro.quotes.store'), $this->quotePayload());
        $quote = ProQuote::sole();

        $this->put(route('pro.quotes.status', $quote), ['status' => 'sent'])->assertRedirect(route('pro.quotes'));
        $quote->refresh();
        $this->assertSame('sent', $quote->status);
        $this->assertStringStartsWith('DEV-', $quote->quote_number);
        $this->assertSame('73282932000074', $quote->seller_snapshot['siret']);

        $pdf = $this->get(route('pro.quotes.download', $quote))->assertOk();
        $this->assertSame($pdf->getContent(), \App\Models\ProfessionalFile::where('kind', 'quote')->sole()->bytes());
        $this->assertStringContainsString('Devis_'.$quote->quote_number.'.pdf', (string) $pdf->headers->get('content-disposition'));
        $html = view('pro.quote-pdf', ['user' => $member, 'quote' => $quote])->render();
        $this->assertStringContainsString('Atelier Test', $html);
        $this->assertStringContainsString('73282932000074', $html);

        $this->post(route('pro.invoices.store'), $this->invoicePayload());
        $invoice = ProInvoice::sole();
        $this->post(route('pro.invoices.sendEmail', $invoice), ['email' => 'client@example.test'])->assertRedirect();
        $invoice->refresh();
        $this->assertDatabaseHas('professional_files', ['kind' => 'invoice', 'source_key' => $invoice->id, 'origin' => 'email']);
        $this->assertSame('sent', $invoice->status);
        $this->assertStringStartsWith('FAC-', $invoice->invoice_number);
        $this->assertStringContainsString('73282932000074', view('pro.invoice-pdf', ['user' => $member, 'invoice' => $invoice])->render());
        $this->get(route('pro.invoices.download', $invoice))->assertOk();
    }

    public function test_a_premium_subscriber_has_no_limit(): void
    {
        $member = $this->privateMember();
        ProSubscription::create(['user_id' => $member->id, 'plan' => 'monthly', 'amount' => 9.99, 'status' => 'active',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);

        $this->actingAs($member);
        foreach (range(1, 3) as $i) {
            $this->post(route('pro.quotes.store'), $this->quotePayload())->assertRedirect(route('pro.quotes'))->assertSessionHas('success');
            $this->post(route('pro.invoices.store'), $this->invoicePayload())->assertRedirect(route('pro.invoices'))->assertSessionHas('success');
        }
        $this->assertSame(3, ProQuote::count());
        $this->assertSame(3, ProInvoice::count());

        $third = ProQuote::latest('id')->first();
        $this->put(route('pro.quotes.status', $third), ['status' => 'sent'])->assertRedirect(route('pro.quotes'));
        $this->assertSame('sent', $third->fresh()->status);

        $this->get(route('pro.quotes'))->assertOk()->assertSee('Premium actif : devis sans limite.')
            ->assertSee(route('pro.quotes.create'), false)->assertDontSee('devis gratuits sont utilisés');
    }

    public function test_a_professional_with_prior_drafts_can_issue_during_the_trial(): void
    {
        $pro = User::factory()->completeForVerification()->create([
            'account_type' => 'professionnel', 'user_type' => 'professionnel', 'business_type' => 'entreprise',
            'is_service_provider' => true, 'identity_verified' => true, 'company_name' => 'Entreprise Test', 'siret' => '73282932000074',
            'pro_terms_accepted_at' => now(), 'pro_terms_version' => config('legal.pro_terms_version'),
        ]);
        $this->assertTrue($pro->canIssueCommercialDocuments());
        $drafts = collect(range(1, 3))->map(fn () => $this->draftQuote($pro));

        $this->actingAs($pro)->get(route('pro.quotes.create'))->assertOk();
        $this->put(route('pro.quotes.status', $drafts[0]), ['status' => 'sent'])->assertRedirect(route('pro.quotes'));
        $this->assertSame('sent', $drafts[0]->fresh()->status);
        $this->assertStringContainsString('73282932000074', view('pro.quote-pdf', ['user' => $pro, 'quote' => $drafts[0]->fresh()])->render());

        $this->travel(8)->days();
        $this->flushSession()->actingAs($pro);
        $this->put(route('pro.quotes.status', $drafts[2]), ['status' => 'sent'])->assertRedirect(route('pro.dashboard'))
            ->assertSessionHas('warning');
        $this->get(route('pro.quotes.download', $drafts[0]))->assertOk();
        $this->assertSame('draft', $drafts[2]->fresh()->status);
        $this->assertStringStartsWith('BROUILLON-DEV-', $drafts[2]->fresh()->quote_number);
    }

    public function test_credit_notes_are_not_counted_and_deposit_invoices_are(): void
    {
        $member = $this->privateMember();
        $allowance = app(CommercialDocumentAllowance::class);
        ProInvoice::create($this->invoiceRow($member, ['kind' => ProInvoice::KIND_CREDIT_NOTE, 'status' => ProInvoice::STATUS_ISSUED]));
        $this->assertSame(0, $allowance->used($member, CommercialDocumentAllowance::INVOICE));

        ProInvoice::create($this->invoiceRow($member, ['kind' => ProInvoice::KIND_DEPOSIT]));
        ProInvoice::create($this->invoiceRow($member));
        $this->assertSame(2, $allowance->used($member, CommercialDocumentAllowance::INVOICE));
        $this->assertTrue($allowance->canCreate($member, CommercialDocumentAllowance::INVOICE));
        \App\Services\DocumentAccess::begin($member);
        $this->travel(8)->days();
        $this->assertFalse($allowance->canCreate($member, CommercialDocumentAllowance::INVOICE));

        // Une facture d'acompte après l’essai est refusée, sans rien créer.
        $quote = $this->draftQuote($member, ['status' => 'accepted', 'deposit_percentage' => 30]);
        $this->actingAs($member)->post(route('pro.quotes.deposit-invoice', $quote))->assertRedirect(route('pro.dashboard'))
            ->assertSessionHas('warning');
        $this->assertSame(3, ProInvoice::count());
    }

    public function test_the_menu_opens_quotes_and_invoices_without_a_lock_to_every_member(): void
    {
        $member = $this->privateMember();
        $privateProvider = User::factory()->create(['is_service_provider' => true, 'account_type' => 'particulier', 'user_type' => 'particulier']);

        foreach ([$member, $privateProvider] as $user) {
            $html = $this->actingAs($user)->get(route('pro.quotes'))->assertOk()->getContent();
            $start = strpos($html, 'id="proSidebar"');
            $this->assertNotFalse($start, 'Le menu de l’espace Pro est affiché.');
            $menu = substr($html, $start, strpos($html, '</aside>', $start) - $start);

            $this->assertMatchesRegularExpression('#href="'.preg_quote(route('pro.quotes'), '#').'"[^>]*data-pro-nav="quotes"#', $menu);
            $this->assertMatchesRegularExpression('#href="'.preg_quote(route('pro.invoices'), '#').'"[^>]*data-pro-nav="invoices"#', $menu);
            $this->assertStringNotContainsString('fa-lock', $menu);
            $this->assertStringNotContainsString('Statut professionnel requis', $menu);
        }

        // Un membre qui n'est pas prestataire ne voit aucun outil de prestataire.
        $this->actingAs($member)->get(route('pro.invoices'))->assertOk()
            ->assertDontSee('data-pro-nav="opportunities"', false)
            ->assertDontSee('data-pro-nav="clients"', false);
    }

    private function privateMember(): User
    {
        return User::factory()->create([
            'account_type' => 'particulier', 'user_type' => 'particulier', 'is_service_provider' => false,
            'identity_verified' => false, 'siret' => null, 'company_name' => null,
        ]);
    }

    private function draftQuote(User $user, array $overrides = []): ProQuote
    {
        return ProQuote::create(array_merge([
            'seller_snapshot' => \Tests\Support\CommercialExample::snapshot(), 'client_address' => 'Rue du test',
            'operation_type' => 'services', 'valid_until' => now()->addMonth(),
            'user_id' => $user->id, 'quote_number' => 'BROUILLON-DEV-'.uniqid(), 'client_name' => 'Client Test', 'subject' => 'Peinture',
            'items' => [['description' => 'Peinture', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]],
            'subtotal' => 100, 'tax_rate' => 20, 'tax_amount' => 20, 'total' => 120, 'status' => 'draft',
        ], $overrides));
    }

    private function invoiceRow(User $user, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $user->id, 'invoice_number' => 'FAC-TEST-'.uniqid(), 'client_name' => 'Client Test', 'subject' => 'Intervention',
            'items' => [['description' => 'Intervention', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]],
            'subtotal' => 100, 'tax_rate' => 20, 'tax_amount' => 20, 'total' => 120, 'status' => 'draft',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function quotePayload(): array
    {
        return \Tests\Support\CommercialExample::fields() + [
            'client_name' => 'Client Exemple', 'client_email' => 'client@example.test', 'client_address' => '1 rue du Client',
            'subject' => 'Travaux de peinture', 'operation_type' => 'services',
            'items' => [['description' => 'Peinture', 'quantity' => 2, 'unit_price' => 50]],
            'tax_rate' => 20, 'valid_until' => now()->addDays(30)->format('Y-m-d'), 'is_free' => 1,
        ];
    }

    /** @return array<string, mixed> */
    private function invoicePayload(): array
    {
        return \Tests\Support\CommercialExample::fields() + [
            'client_name' => 'Client Exemple', 'client_email' => 'client@example.test', 'client_type' => 'individual',
            'subject' => 'Travaux de peinture', 'operation_type' => 'services', 'service_date' => now()->format('Y-m-d'),
            'items' => [['description' => 'Peinture', 'quantity' => 2, 'unit_price' => 50]],
            'tax_rate' => 20, 'due_date' => now()->addDays(30)->format('Y-m-d'),
            'payment_terms' => 'Paiement à 30 jours.', 'early_payment_discount' => 'Néant',
        ];
    }
}
