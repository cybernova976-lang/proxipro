<?php

namespace Tests\Feature\Pro;

use App\Models\User;
use App\Services\EInvoicing\PartnerApi;
use App\Services\EInvoicing\ProductionCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ProductionCheckTest extends TestCase
{
    use RefreshDatabase;

    private array $company = ['env' => 'production', 'id' => 28, 'number_scheme' => 'fr_siren', 'number' => '999999998'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://prokejem.example',
            'legal.registration_number' => '999 999 998',
            'einvoicing.partner.client_id' => 'publisher-app',
            'einvoicing.partner.secret' => 'private-test-value',
            'einvoicing.partner.pilot_ids' => [],
            'einvoicing.sandbox.client_id' => 'other',
            'einvoicing.sandbox.secret' => 'other-secret',
        ]);
        Http::preventStrayRequests();
    }

    private function fakePartner(): void
    {
        Http::fake([
            PartnerApi::HOST.'/oauth2/token' => Http::response(['access_token' => 'test-only-access', 'token_type' => 'Bearer']),
            PartnerApi::HOST.'/v1.beta/companies/me' => fn () => Http::response($this->company),
        ]);
    }

    public function test_only_principal_can_explicitly_check_the_publisher_without_granting_member_access(): void
    {
        $this->fakePartner();
        $url = route('admin.einvoices.verify');
        $this->actingAs(User::factory()->delegatedAdmin()->create())->post($url)->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Vérifier la connexion')->assertDontSee('Connexion de l’éditeur vérifiée');
        Http::assertNothingSent();
        $this->post($url)->assertRedirectToRoute('admin.einvoices')->assertSessionHas('success');
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Connexion de l’éditeur vérifiée')
            ->assertDontSee('test-only-access')->assertDontSee('private-test-value')->assertDontSee('publisher-app');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === PartnerApi::HOST.'/oauth2/token'
            && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'publisher-app' && $r['client_secret'] === 'private-test-value');
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === PartnerApi::HOST.'/v1.beta/companies/me'
            && $r->hasHeader('Authorization', 'Bearer test-only-access'));
        $this->assertDatabaseCount('super_pdp_connections', 0);
        $this->assertDatabaseCount('electronic_documents', 0);
        $this->assertSame([], config('einvoicing.partner.pilot_ids'));
        config(['einvoicing.partner.secret' => 'rotated']);
        $this->assertNull(app(ProductionCheck::class)->lastVerifiedAt());
        config(['einvoicing.partner.secret' => 'private-test-value']);
        $this->travel(25)->hours();
        $this->assertNull(app(ProductionCheck::class)->lastVerifiedAt());
    }

    public function test_rejects_missing_or_reused_credentials_and_non_https_before_any_call(): void
    {
        Http::fake();
        foreach (['einvoicing.partner.secret' => 'other-secret', 'einvoicing.partner.client_id' => 'other',
            'legal.registration_number' => '', 'app.url' => 'http://example.test'] as $key => $invalid) {
            $saved = config($key);
            config([$key => $invalid]);
            $this->artisan('einvoices:check-production')->assertFailed();
            config([$key => $saved]);
        }
        Http::assertNothingSent();
    }

    public function test_sandbox_or_wrong_company_clears_previous_success(): void
    {
        $this->fakePartner();
        $this->artisan('einvoices:check-production')->assertSuccessful();
        $this->assertNotNull(app(ProductionCheck::class)->lastVerifiedAt());
        $original = $this->company;
        foreach (['env' => 'sandbox', 'number' => '999999980', 'id' => 0, 'number_scheme' => 'other'] as $key => $value) {
            $this->company = [$key => $value] + $original;
            $this->artisan('einvoices:check-production')->assertFailed();
            $this->assertNull(app(ProductionCheck::class)->lastVerifiedAt());
        }
    }

    public function test_failed_authentication_never_displays_partner_body_or_follows_redirect(): void
    {
        Http::fake([PartnerApi::HOST.'/oauth2/token' => Http::response('sensitive-body', 307, ['Location' => 'https://example.test'])]);
        $this->artisan('einvoices:check-production')->doesntExpectOutputToContain('sensitive-body')
            ->doesntExpectOutputToContain('private-test-value')->assertFailed();
        Http::assertSentCount(1);
        $this->assertNull(app(ProductionCheck::class)->lastVerifiedAt());
    }
}
