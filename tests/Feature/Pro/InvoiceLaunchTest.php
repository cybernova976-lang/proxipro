<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\ProSubscription;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PilotHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class InvoiceLaunchTest extends TestCase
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
        Http::fake();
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

    private function prepareInvoice(): Document
    {
        $invoice = $this->invoice;
        $this->put(route('pro.invoices.status', $invoice), ['status' => 'finalize'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('Finalisée', $invoice->fresh()->getStatusLabel());
        $this->assertNull($invoice->fresh()->sent_at);
        $this->assertDatabaseCount('electronic_documents', 0);
        $this->get(route('pro.invoices.show', $invoice))->assertOk()->assertSee('Envoyer le PDF')->assertSee('Factur-X et suivi');
        $params = ['destination' => 'france', 'operation' => 'france'];
        $this->get(route('pro.einvoices.prepare', $invoice).'?'.http_build_query($params))
            ->assertOk()->assertSee('Créer le Factur-X')->assertSee('Voir ma prochaine étape')->assertDontSee('Rechercher dans l’annuaire');
        $this->post(route('pro.einvoices.generate', $invoice), $params + ['address' => '0225:999999980'])->assertRedirect();

        return Document::sole();
    }

    public function test_metropolitan_business_can_prepare_but_not_dispatch_or_claim_delivery(): void
    {
        Mail::fake();
        $this->get(route('pro.invoices'))->assertOk()->assertSee('Finaliser la facture')->assertDontSee('>Envoyer</button>', false);
        $doc = $this->prepareInvoice();
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Vérifier mon accès à SUPER PDP')
            ->assertSee('Avant le dépôt')->assertSee('Facture et client')->assertSee('Droit de dépôt')
            ->assertDontSee('Envoyer la facture électronique')->assertDontSee('Vérifier le destinataire');
        $this->get(route('pro.einvoices.partner.index'))->assertOk()->assertSee('Envoi réel fermé');
        $this->post(route('pro.einvoices.partner.review', $doc))->assertSessionHas('error');
        $this->assertSame('prepared', $doc->fresh()->state);
        $this->assertNull($doc->fresh()->remote_id);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_legacy_finalize_action_and_an_email_via_memory_transport_are_distinct(): void
    {
        $this->put(route('pro.invoices.status', $this->invoice), ['status' => 'sent'])->assertSessionHas('success');
        $this->assertNull($this->invoice->fresh()->sent_at);
        $this->assertSame('Finalisée', $this->invoice->fresh()->getStatusLabel());
        $this->post(route('pro.invoices.sendEmail', $this->invoice), ['email' => 'recipient@example.test'])
            ->assertSessionHas('success');
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame('Envoyée par e-mail', $this->invoice->fresh()->getStatusLabel());
        $this->assertSame('recipient@example.test', $this->invoice->fresh()->sent_to_email);
        $this->assertDatabaseCount('electronic_documents', 0);
        Http::assertNothingSent();
    }

    public function test_cancelled_mail_transport_never_records_a_success_or_renumbers_the_document(): void
    {
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, fn () => false);
        $this->post(route('pro.invoices.sendEmail', $this->invoice), ['email' => 'recipient@example.test'])
            ->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertSame('Finalisée', $this->invoice->fresh()->getStatusLabel());
        $this->assertNull($this->invoice->fresh()->sent_at);
        $this->assertNull($this->invoice->fresh()->sent_to_email);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        Http::assertNothingSent();
    }

    public function test_altered_archive_blocks_the_check_and_directory_lookup(): void
    {
        $doc = $this->prepareInvoice();
        $doc->forceFill(['original' => base64_encode('invalid')])->save();
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Intégrité de l’original non confirmée')
            ->assertDontSee('Envoyer la facture électronique');
        $this->post(route('pro.einvoices.partner.review', $doc))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_local_status_is_scoped_and_delays_and_refusals_are_notified_without_api_calls(): void
    {
        $doc = $this->prepareInvoice();
        $url = route('pro.einvoices.partner.status', $doc);
        $this->getJson($url)->assertOk()->assertJsonCount(3)->assertJsonPath('state', 'prepared')
            ->assertHeader('Cache-Control', 'no-store, private')->assertDontSee($doc->reference);
        DB::table('electronic_documents')->where('id', $doc->id)->update([
            'state' => 'fr:201', 'remote_id' => 801, 'updated_at' => now()->subHours(25),
        ]);
        $this->assertSame(1, PilotHealth::counts()['En transit depuis plus de 24 h']);
        $this->get(route('pro.einvoices.index', ['tab' => 'alerts']))->assertOk()->assertSee($this->invoice->fresh()->invoice_number);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('plus de 24 h');
        foreach (['fr:207', 'fr:208', 'fr:210'] as $state) {
            DB::table('electronic_documents')->where('id', $doc->id)->update(['state' => $state]);
            $this->getJson($url)->assertJsonPath('state', $state);
            $counts = PilotHealth::counts();
            $this->assertSame(0, $counts['En transit depuis plus de 24 h']);
            $this->assertSame(1, $counts[$state === 'fr:210' ? 'Refus client' : 'Litiges et suspensions']);
        }
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Le client a refusé')->assertDontSee('Envoyer la facture électronique');
        $other = User::factory()->completeForVerification()->create(['account_type' => 'professionnel']);
        $this->actingAs($other)->getJson($url)->assertNotFound();
        DB::table('electronic_documents')->where('id', $doc->id)->update(['scope' => 'demo']);
        $this->actingAs($this->owner)->getJson($url)->assertNotFound();
        $this->assertSame(0, PilotHealth::counts()['Refus client']);
        Http::assertNothingSent();
    }
}
