<?php

namespace Tests\Feature\Pro;

use App\Models\ProClient;
use App\Models\ProDocument;
use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProCommercialDocumentsFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Changement de règle du 24/11/2026 : les devis et factures ne sont plus réservés au
     * statut professionnel. Un particulier prestataire ouvre le formulaire (2 devis et
     * 2 factures offerts, voir FreeCommercialDocumentsTest) au lieu d'être renvoyé au statut.
     */
    public function test_particular_provider_can_open_the_quote_form(): void
    {
        $user = User::factory()->create([
            'account_type' => 'particulier',
            'user_type' => 'particulier',
            'is_service_provider' => true,
        ]);

        $this->actingAs($user)->get(route('pro.quotes.create'))
            ->assertOk()
            ->assertSee('Créer un devis');
    }

    public function test_provider_can_upload_a_professional_document_for_review(): void
    {
        config(['filesystems.default' => 'public']);
        Storage::fake('public');
        $user = $this->professional();
        $file = UploadedFile::fake()->create('attestation.pdf', 120, 'application/pdf');

        $this->actingAs($user)->post(route('pro.documents.store'), [
            'title' => 'Attestation de qualification',
            'type' => 'certification',
            'file' => $file,
            'notes' => 'Document en cours de validité.',
        ])->assertRedirect(route('pro.documents'))
            ->assertSessionHasNoErrors();

        $document = ProDocument::sole();
        $this->assertSame('Attestation de qualification', $document->name);
        $this->assertSame('Attestation de qualification', $document->title);
        $this->assertSame('certification', $document->type);
        $this->assertSame('pending', $document->status);
        $this->assertSame('Certificat / Qualification', $document->getTypeLabel());
        Storage::disk('public')->assertMissing($document->file_path);
        $this->get(route('pro.documents.download', $document))->assertOk()->assertDownload();
    }

    /**
     * Changement de règle du 24/11/2026 : l'immatriculation n'est plus exigée pour émettre un
     * des documents offerts. Le devis reçoit son numéro et ne porte aucun SIRET inventé.
     */
    public function test_professional_can_save_but_cannot_issue_a_quote_without_issuer_information(): void
    {
        Mail::fake();
        $user = $this->professional(['siret' => null, 'identity_verified' => false]);

        $this->actingAs($user)->post(route('pro.quotes.store'), $this->quotePayload())
            ->assertRedirect(route('pro.quotes'));

        $quote = ProQuote::sole();
        $this->assertSame('draft', $quote->status);
        $this->assertStringStartsWith('BROUILLON-DEV-', $quote->quote_number);
        $this->assertNotNull($quote->pro_client_id);
        $this->assertDatabaseHas('pro_clients', [
            'id' => $quote->pro_client_id,
            'provider_id' => $user->id,
            'email' => 'client@example.test',
        ]);

        $this->actingAs($user)->post(route('pro.quotes.sendEmail', $quote), [
            'email' => 'client@example.test',
        ])->assertSessionHasErrors('siret');

        $quote->refresh();
        $this->assertSame('draft', $quote->status);
        $this->assertStringStartsWith('BROUILLON-DEV-', $quote->quote_number);
        $this->assertNull($quote->issued_at);
        $this->assertDatabaseCount('pro_document_sequences', 0);
        Mail::assertNothingSent();
    }

    public function test_client_selection_is_scoped_to_the_authenticated_professional(): void
    {
        $owner = $this->professional();
        $attacker = $this->professional();
        $foreignClient = ProClient::create([
            'provider_id' => $owner->id,
            'name' => 'Client privé',
            'email' => 'private@example.test',
        ]);

        $payload = $this->quotePayload() + ['client_id' => $foreignClient->id];

        $this->actingAs($attacker)->post(route('pro.quotes.store'), $payload)
            ->assertSessionHasErrors('client_id');
        $this->assertDatabaseCount('pro_quotes', 0);
    }

    public function test_manually_linking_an_old_invoice_is_scoped_and_preserves_the_original(): void
    {
        $owner = $this->professional();
        $other = $this->professional();
        $client = $owner->proClients()->create(['name' => 'Client A']);
        $foreign = $other->proClients()->create(['name' => 'Client A']);
        $invoice = $owner->proInvoices()->create([
            'invoice_number' => 'FAC-2026-001', 'client_name' => 'Client historique', 'subject' => 'Mission',
            'items' => [['description' => 'Pose', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]],
            'subtotal' => 100, 'tax_rate' => 20, 'tax_amount' => 20, 'total' => 120, 'deposit_deducted' => 20,
            'credited_total' => 10, 'status' => 'paid', 'paid_at' => today(), 'finalized_at' => now(),
        ]);
        $url = route('pro.clients.attach-document', ['invoice', $invoice]);
        $this->actingAs($owner)->post($url, ['client_id' => $foreign->id])->assertSessionHasErrors('client_id');
        $this->assertNull($invoice->refresh()->pro_client_id);
        $this->post($url, ['client_id' => $client->id])->assertSessionHas('success');
        $this->assertSame('Client historique', $invoice->refresh()->client_name);
        $this->assertSame($client->id, $invoice->pro_client_id);
        $this->post($url, ['client_id' => $client->id])->assertNotFound();
        $this->get(route('pro.clients'))->assertOk()->assertViewHas('clients', fn ($list) =>
            $list->first()->settled_count === 1 && (float) $list->first()->settled_total === 90.0);
    }

    public function test_invoice_gets_final_number_on_send_and_is_then_immutable(): void
    {
        config(['mail.default' => 'array']);
        $user = $this->professional([
            'identity_verified' => true,
            'pro_terms_accepted_at' => now(),
            'pro_terms_version' => config('legal.pro_terms_version'),
        ]);

        $this->travelTo('2026-12-17 10:00:00');
        $this->actingAs($user)->post(route('pro.invoices.store'), $this->invoicePayload())
            ->assertRedirect(route('pro.invoices'));

        $invoice = ProInvoice::sole();
        $this->assertStringStartsWith('BROUILLON-FAC-', $invoice->invoice_number);

        $this->post(route('pro.invoices.sendEmail', $invoice), [
            'email' => 'client@example.test',
            'message' => 'Votre facture.',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('sent', $invoice->status);
        $this->assertStringStartsWith('FAC-'.now()->year.'-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT).'-', $invoice->invoice_number);
        $this->assertNotNull($invoice->finalized_at);
        $this->assertNotNull($invoice->sent_at);
        $this->assertSame($user->company_name, $invoice->seller_snapshot['name']);

        $this->get(route('pro.invoices.edit', $invoice))
            ->assertRedirect(route('pro.invoices.show', $invoice));
        $this->delete(route('pro.invoices.destroy', $invoice))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pro_invoices', ['id' => $invoice->id]);
    }

    public function test_marking_invoice_paid_updates_client_revenue_only_once(): void
    {
        $user = $this->professional([
            'identity_verified' => true,
            'pro_terms_accepted_at' => now(),
            'pro_terms_version' => config('legal.pro_terms_version'),
        ]);
        $client = ProClient::create(['provider_id' => $user->id, 'name' => 'Client A']);
        $invoice = ProInvoice::create([
            'user_id' => $user->id,
            'pro_client_id' => $client->id,
            'invoice_number' => 'FAC-'.now()->year.'-000001-0001',
            'client_name' => 'Client A',
            'subject' => 'Mission',
            'items' => [['description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]],
            'subtotal' => 100,
            'tax_rate' => 20,
            'tax_amount' => 20,
            'total' => 120,
            'status' => 'sent',
            'finalized_at' => now(),
        ]);

        $this->actingAs($user)->put(route('pro.invoices.status', $invoice), [
            'status' => 'paid',
            'payment_method' => 'virement',
        ])->assertRedirect(route('pro.invoices'));

        $this->put(route('pro.invoices.status', $invoice), [
            'status' => 'paid',
            'payment_method' => 'virement',
        ])->assertSessionHas('error');

        $client->refresh();
        $this->assertSame('120.00', $client->total_revenue);
        $this->assertSame(1, $client->total_projects);
    }

    private function professional(array $overrides = []): User
    {
        return User::factory()->completeForVerification()->create(array_merge([
            'account_type' => 'professionnel',
            'user_type' => 'professionnel',
            'is_service_provider' => true,
            'identity_verified' => true,
            'company_name' => 'Entreprise Test',
            'siret' => '12345678900012',
            'business_type' => 'entreprise',
        ], $overrides));
    }

    /** @return array<string, mixed> */
    private function quotePayload(): array
    {
        return [
            'client_name' => 'Client Exemple',
            'client_email' => 'client@example.test',
            'client_address' => '1 rue du Client',
            'subject' => 'Travaux de peinture',
            'operation_type' => 'services',
            'execution_location' => 'Paris',
            'items' => [['description' => 'Peinture', 'quantity' => 2, 'unit_price' => 50]],
            'tax_rate' => 20,
            'valid_until' => now()->addDays(30)->format('Y-m-d'),
            'is_free' => 1,
            'deposit_percentage' => 30,
        ];
    }

    /** @return array<string, mixed> */
    private function invoicePayload(): array
    {
        return [
            'client_name' => 'Client Exemple',
            'client_email' => 'client@example.test',
            'client_address' => '1 rue du Client',
            'client_type' => 'business',
            'client_registration_number' => '552100554',
            'seller_name' => 'Entreprise Test', 'seller_address' => '1 rue du test', 'legal_form' => 'EI',
            'siret' => '73282932000074', 'territory' => 'france', 'vat_regime' => 'standard',
            'tva_number' => 'FR44732829320',
            'subject' => 'Travaux de peinture',
            'operation_type' => 'services',
            'service_date' => now()->format('Y-m-d'),
            'items' => [['description' => 'Peinture', 'quantity' => 2, 'unit_price' => 50]],
            'tax_rate' => 20,
            'due_date' => now()->addDays(30)->format('Y-m-d'),
            'payment_method' => 'virement',
            'payment_terms' => 'Paiement à 30 jours.',
            'early_payment_discount' => 'Néant',
            'late_penalty_rate' => 12,
        ];
    }
}
