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
            'number' => $number, 'date' => '2026-12-17', 'valid_until' => '2027-01-17',
            'seller_name' => 'Atelier démo', 'seller_address' => 'Rue du test',
            'client_name' => 'Exemple privé', 'client_address' => '2 rue du test',
            'subject' => 'Agencement', 'operation_type' => 'services',
            'items' => [
                ['description' => 'Pose', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10, 'tax_rate' => 20],
                ['description' => 'Matériel', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => '5.50'],
            ],
            'service_date' => '2026-12-17', 'due_date' => '2026-12-24', 'payment_method' => 'virement',
            'client_type' => 'individual', 'early_payment_discount' => 'Aucun', 'payment_terms' => 'À réception',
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
                ->assertSee('APERÇU')->assertSee('4,99 €')->assertDontSee(route('tool-documents.download', $locked));
            $this->get(route('tool-documents.edit', $locked))->assertOk()->assertSee('Exemple privé');
            $this->get(route('tool-documents.download', $locked).'?paid=1')->assertForbidden();
            $this->post(route('tool-documents.pay', $locked))->assertRedirect(route('login'));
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
            ->assertRedirect(route('tool-documents.show', $locked));
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, $locked->refresh()->user_id);
        $this->assertSame($locked->id, $this->make('quote', 'DEV-02')->id);
        $this->get(route('tool-documents.show', $locked))->assertOk()->assertSee('Payer 4,99 €')->assertSee('Exemple privé');
        $this->get(route('tool-documents.download', $locked))->assertForbidden();
        $this->withCookie(ToolDocument::COOKIE, str_repeat('b', 64));
        $this->assertFalse($this->make('quote', 'DEV-03')->is_free);
        $this->assertTrue($this->make('invoice', 'FAC-01')->is_free);
    }

    public function test_existing_account_continues_to_payment_after_login(): void
    {
        $user = User::factory()->create(['password' => Hash::make('paiement-test-2026'), 'is_active' => true]);
        $this->make('invoice', 'FAC-01');
        $locked = $this->make('invoice', 'FAC-02');
        $this->post(route('tool-documents.continue', [$locked, 'login']))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'paiement-test-2026'])
            ->assertRedirect(route('tool-documents.show', $locked));
        $this->assertSame($user->id, $locked->refresh()->user_id);
        $this->get(route('tools.create-invoice'))->assertOk()->assertSee('FAC-02');
    }

    // Earlier payment suites alias Stripe\Checkout\Session. The signed payload needs the real SDK class.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_signed_webhook_unlocks_the_pdf_even_if_the_buyer_closes_the_checkout_tab(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->make('quote', 'DEV-01');
        $doc = $this->make('quote', 'DEV-02');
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

    public function test_checkout_is_bound_to_one_document_and_only_the_correct_verified_payment_unlocks_it(): void
    {
        $checkout = new class extends ToolDocumentCheckout {
            public int $calls = 0;
            public object $session;
            protected function createSession(array $params, string $key): object
            {
                $this->calls++;

                return $this->session = (object) ($params + [
                    'id' => 'cs_test_document', 'payment_status' => 'unpaid', 'status' => 'open',
                    'url' => 'https://checkout.stripe.com/test', 'currency' => 'eur', 'amount_total' => 499,
                ]);
            }
            protected function retrieveSession(string $id): object
            {
                return $this->session;
            }
        };
        $this->app->instance(ToolDocumentCheckout::class, $checkout);
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->make('invoice', 'FAC-01');
        $locked = $this->make('invoice', 'FAC-02');
        $pay = route('tool-documents.pay', $locked);
        $return = route('tool-documents.success', $locked);
        $show = route('tool-documents.show', $locked);
        $this->post($pay, ['amount' => 1])->assertRedirect('https://checkout.stripe.com/test');
        $session = $checkout->session;
        $price = $session->line_items[0]['price_data'];
        $this->assertSame(499, $price['unit_amount']);
        $this->assertSame('eur', $price['currency']);
        $this->get($show.'?annule=1')->assertSee('Paiement annulé');
        $this->post($pay)->assertRedirect($session->url);
        $this->assertSame(1, $checkout->calls);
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
        $this->assertSame(1, Transaction::where('stripe_session_id', $session->id)->count());
        $this->post($pay)->assertRedirect($show);
        $this->get(route('tool-documents.download', $locked))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertFalse($this->make('invoice', 'FAC-03')->canDownload());
        $this->actingAs(User::factory()->create());
        $this->get(route('tool-documents.download', $locked))->assertNotFound();
        $this->post($pay)->assertNotFound();
        $this->get($return.'?session_id='.$session->id)->assertNotFound();
    }
}
