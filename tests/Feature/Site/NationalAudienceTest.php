<?php

namespace Tests\Feature\Site;

use App\Models\User;
use App\Services\IpGeolocationService;
use App\Support\ToolCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NationalAudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_starts_in_france_and_preserves_a_choice_after_a_validation_error(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('value="France" selected', false)
            ->assertDontSee('value="Mayotte" selected', false)
            ->assertSee('>+33</span>', false);

        foreach (['Mayotte' => '262', 'Belgique' => '32'] as $country => $code) {
            $this->withSession(['_old_input' => ['country' => $country]])->get(route('register'))->assertOk()
                ->assertSee('value="'.$country.'" selected', false)
                ->assertSee('>+'.$code.'</span>', false);
        }
    }

    public function test_no_location_is_persisted_if_the_providers_fail_or_return_an_old_fallback(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $user = User::factory()->create(['city' => null, 'country' => null]);
        $service = app(IpGeolocationService::class);
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        $legacy = [
            'source' => 'default', 'latitude' => IpGeolocationService::DEFAULT_LATITUDE,
            'longitude' => IpGeolocationService::DEFAULT_LONGITUDE, 'city' => 'Mamoudzou',
            'country' => 'Mayotte', 'detected_at' => now()->toISOString(),
        ];
        session()->put('user_geolocation', $legacy);
        $this->assertNull($service->detectUserLocation($user, Request::create('/')));
        $this->assertNull($service->detectUserLocation($user, $request));
        $this->assertNull($service->detectUserLocation($user, $request));
        Http::assertSentCount(2);
        Cache::put('ip_geo_'.md5($request->ip()), $legacy, 60);
        $this->assertNull($service->detectUserLocation($user, $request));
        $this->assertNull(session('user_geolocation'));
        $user->refresh();
        foreach (['detected_city', 'detected_country', 'latitude', 'longitude'] as $column) {
            $this->assertNull($user->$column, $column);
        }
    }

    public function test_legacy_coordinates_are_ignored_but_a_real_position_at_the_same_place_is_kept(): void
    {
        $user = new User([
            'latitude' => IpGeolocationService::DEFAULT_LATITUDE,
            'longitude' => IpGeolocationService::DEFAULT_LONGITUDE,
            'geo_source' => 'default', 'detected_city' => 'Mamoudzou', 'detected_country' => 'Mayotte',
        ]);
        $service = app(IpGeolocationService::class);
        session()->put('user_geolocation', [
            'source' => 'profile_coordinates', 'latitude' => $user->latitude,
            'longitude' => $user->longitude, 'detected_at' => now()->toISOString(),
        ]);
        $this->assertNull($service->detectUserLocation($user));
        $user->geo_source = 'browser';
        $this->assertSame('Mamoudzou', $service->detectUserLocation($user)['city']);
    }

    public function test_the_registered_office_is_separate_from_the_public_description(): void
    {
        $html = $this->get(route('about'))->assertOk()->getContent();
        $this->assertStringContainsString('Partout en France, en métropole et en outre-mer', $html);
        $this->assertStringContainsString(e(config('legal.address')), $html);
        $this->assertStringNotContainsString('basée à Mayotte', $html);
    }

    public function test_national_guides_keep_local_advice_available_on_request(): void
    {
        $local = route('tools.mayotte-invoicing');
        $this->assertStringNotContainsString('Mayotte', ToolCatalog::PAGES['e-invoicing']['description']);
        $this->get(route('tools.index'))->assertOk()
            ->assertSeeInOrder(['<details class="card biz-guides"', 'Facturer selon le client', 'href="'.$local.'"', '</details>'], false);
        $this->get(route('tools.e-invoicing'))->assertOk()
            ->assertSeeInOrder(['<details id="client-ue">', 'VIES', '<details id="outre-mer">', 'href="'.$local.'"'], false)
            ->assertDontSee('href="#cas-particuliers">Voir les cas particuliers, dont Mayotte', false);
        foreach (['create-quote', 'create-invoice'] as $tool) {
            $this->get(route('tools.'.$tool))->assertOk()
                ->assertDontSee('href="'.$local.'"', false)
                ->assertViewHas('data', fn ($data) => $data['territory'] === 'france' && $data['vat_regime'] === 'standard');
        }
    }
}
