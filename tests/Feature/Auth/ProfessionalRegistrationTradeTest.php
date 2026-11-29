<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Support\ServicePageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Un professionnel choisit son métier dès l'inscription : sans métier, il
 * n'apparaît sur aucune page Services et aucune demande ne lui correspond.
 */
class ProfessionalRegistrationTradeTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'atelier.martin@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Setting::set('email_verification_enabled', '0');
    }

    public function test_the_registration_form_asks_a_professional_for_a_trade_from_the_catalog(): void
    {
        $response = $this->get(route('register', ['account_type' => 'professionnel']))->assertOk()
            ->assertSee('Votre métier *')
            ->assertSee('name="trade_category"', false)
            ->assertSee('name="trade"', false)
            ->assertSee('<option value="Bricolage &amp; Travaux"', false);

        // Les métiers de chaque catégorie sont fournis au formulaire, sans balise ouverte par une valeur du catalogue.
        $this->assertMatchesRegularExpression('/const registerTradesByCategory = \{.*Plombier.*\};/u', $response->getContent());
    }

    public function test_a_professional_cannot_register_without_a_trade(): void
    {
        $this->from(route('register'))->post(route('register'), $this->payload(['trade_category' => '', 'trade' => '']))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'trade_category' => 'Choisissez la catégorie de votre activité.',
                'trade' => 'Choisissez votre métier.',
            ]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->assertDatabaseCount('user_services', 0);
    }

    public function test_the_trade_must_belong_to_the_chosen_category(): void
    {
        $this->from(route('register'))->post(route('register'), $this->payload(['trade_category' => 'Jardinage & Extérieur']))
            ->assertSessionHasErrors(['trade' => 'Veuillez choisir un métier de cette catégorie dans la liste proposée.'])
            ->assertSessionDoesntHaveErrors(['trade_category']);

        $this->from(route('register'))->post(route('register'), $this->payload(['trade_category' => 'Catégorie inventée']))
            ->assertSessionHasErrors(['trade_category', 'trade']);

        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->assertDatabaseCount('user_services', 0);
    }

    public function test_a_registered_professional_appears_on_the_trade_and_city_pages_at_once(): void
    {
        $this->post(route('register'), $this->payload())->assertSessionHasNoErrors();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue((bool) $user->is_service_provider);
        $this->assertSame('Plombier', $user->profession);
        $this->assertSame('Bricolage & Travaux', $user->service_category);
        $this->assertSame(['Plombier'], $user->service_subcategories);
        $this->assertDatabaseHas('user_services', [
            'user_id' => $user->id,
            'main_category' => 'Bricolage & Travaux',
            'subcategory' => 'Plombier',
            'is_active' => true,
        ]);
        $this->assertTrue($user->hasIndexableProfile());

        $category = ServicePageCatalog::slug('Bricolage & Travaux');
        $trade = ServicePageCatalog::slug('Plombier');
        $tradeUrl = route('services.trade', [$category, $trade]);
        $cityUrl = route('services.city', [$category, $trade, 'lyon']);

        auth()->logout();
        $this->get($tradeUrl)->assertOk()
            ->assertSee('Atelier Martin')
            ->assertDontSee('<meta name="robots" content="noindex', false);
        $this->get($cityUrl)->assertOk()
            ->assertSee('<h1>Plombier à Lyon</h1>', false)
            ->assertSee('Atelier Martin');
        $this->get(route('sitemap'))->assertOk()
            ->assertSee('<loc>'.$tradeUrl.'</loc>', false)
            ->assertSee('<loc>'.$cityUrl.'</loc>', false)
            ->assertSee('<loc>'.route('profile.public', $user->id).'</loc>', false);
    }

    public function test_a_private_individual_still_registers_without_any_trade(): void
    {
        $this->post(route('register'), [
            'account_type' => 'particulier', 'firstname' => 'Amina', 'lastname' => 'Martin',
            'email' => 'amina.martin@example.test', 'country' => 'France', 'city' => 'Paris',
            'password' => 'mot-de-passe-solide-2026', 'password_confirmation' => 'mot-de-passe-solide-2026',
            'terms' => '1', 'website_url' => '',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'amina.martin@example.test')->firstOrFail();
        $this->assertFalse((bool) $user->is_service_provider);
        $this->assertNull($user->profession);
        $this->assertDatabaseCount('user_services', 0);
    }

    public function test_a_provider_profile_with_nothing_to_show_is_not_proposed_to_search_engines(): void
    {
        $empty = User::factory()->create(['is_active' => true, 'profile_public' => true, 'is_service_provider' => true, 'city' => 'Brest']);
        $profileUrl = route('profile.public', $empty->id);

        // Le profil reste consultable, mais il n'est ni indexé ni dans le sitemap.
        $this->get($profileUrl)->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false)
            ->assertDontSee('application/ld+json', false);
        $this->get(route('sitemap'))->assertOk()->assertDontSee('<loc>'.$profileUrl.'</loc>', false);

        // Une présentation suffit à le rendre utile à un visiteur.
        $empty->update(['bio' => 'Technicien de maintenance informatique depuis quatorze ans.']);

        $this->get($profileUrl)->assertOk()
            ->assertDontSee('<meta name="robots" content="noindex', false)
            ->assertSee('application/ld+json', false);
        $this->get(route('sitemap'))->assertOk()->assertSee('<loc>'.$profileUrl.'</loc>', false);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'account_type' => 'professionnel',
            'business_type' => 'auto_entrepreneur',
            'company_name' => 'Atelier Martin',
            'email' => self::EMAIL,
            'country' => 'France',
            'city' => 'Lyon',
            'password' => 'mot-de-passe-solide-2026',
            'password_confirmation' => 'mot-de-passe-solide-2026',
            'terms' => '1',
            'website_url' => '',
            'trade_category' => 'Bricolage & Travaux',
            'trade' => 'Plombier',
        ], $overrides);
    }
}
