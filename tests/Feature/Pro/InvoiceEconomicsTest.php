<?php

namespace Tests\Feature\Pro;

use App\Models\User;
use App\Services\EInvoicing\InvoiceEconomics;
use App\Support\ProviderSubscriptionPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InvoiceEconomicsTest extends TestCase
{
    use RefreshDatabase;

    private const PLANS = [
        'monthly' => ['enabled' => true, 'amount' => 9.99, 'billing' => 'recurring', 'months' => 1],
        'pass' => ['enabled' => true, 'amount' => 49, 'billing' => 'one_time', 'months' => 6],
        'hidden' => ['enabled' => false],
    ];

    public function test_costs_include_one_card_fee_per_pass_and_use_the_global_annual_minimum_once(): void
    {
        $calculator = new InvoiceEconomics;
        $baseline = $calculator->project($calculator::defaults(), self::PLANS);
        $this->assertCount(2, $baseline);
        $this->assertEqualsWithDelta(0.47, $baseline['monthly']['stripe'], 0.0001);
        $this->assertEqualsWithDelta(0.99 / 6, $baseline['pass']['stripe'], 0.0001);
        $this->assertEqualsWithDelta(1.98, $baseline['pass']['storage'], 0.0001);
        $this->assertEqualsWithDelta(3.0083, $baseline['monthly']['balance'], 0.0001);
        $this->assertEqualsWithDelta(1.79389, $baseline['pass']['balance'], 0.0001);
        $this->assertSame(86, $baseline['pass']['limit']);
        $this->assertSame(8, $baseline['monthly']['customers']);
        $this->assertSame(11, $baseline['pass']['customers']);
        $this->assertLessThan(0, $baseline['pass']['stress']);
        $this->assertLessThan($baseline['pass']['balance'], $baseline['pass']['stress']);
        $low = $calculator->project(['volume' => 0, 'checks' => 0] + $calculator::defaults(), self::PLANS);
        $this->assertEqualsWithDelta(10 / 12 / 25, $low['monthly']['platform'], 0.0001);
    }

    public function test_optional_progressive_rates_are_pooled_and_costs_above_revenue_are_visible(): void
    {
        $inputs = ['volume' => 5000, 'pricing' => 'tiers', 'fixed' => 900] + InvoiceEconomics::defaults();
        $plans = (new InvoiceEconomics)->project($inputs, self::PLANS);
        $this->assertEqualsWithDelta((100 + 450 + 62.50 + 50 / 12) / 25, $plans['monthly']['platform'], 0.0001);
        $this->assertSame(-1, $plans['pass']['limit']);
    }

    public function test_simulation_is_principal_only_and_does_not_change_the_catalogue(): void
    {
        Http::preventStrayRequests();
        $plans = ProviderSubscriptionPlans::catalog();
        $url = route('admin.einvoices.economics');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.einvoices'))->assertOk()->assertSee($url);
        $response = $this->get($url.'?volume=200&vat=0')->assertOk()->assertSee('Hypothèses de travail')->assertSee('Activité observée');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($url.'?accounts=0')->assertStatus(422);
        $this->assertSame($plans, ProviderSubscriptionPlans::catalog());
        Http::assertNothingSent();
    }
}
