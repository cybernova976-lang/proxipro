<?php

namespace Tests\Feature\Site;

use App\Models\Ad;
use App\Models\User;
use App\Models\UserService;
use App\Support\ServicePageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages publiques « Services » : une adresse propre par catégorie, par métier
 * et par métier + ville, et rien de proposé aux moteurs sans contenu réel.
 */
class ServicePagesTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORY = 'Bricolage & Travaux';

    private const TRADE = 'Plombier';

    public function test_every_catalog_entry_has_a_unique_readable_address_and_its_own_text(): void
    {
        $categories = ServicePageCatalog::categories();
        $this->assertNotEmpty($categories);

        $slugs = array_column($categories, 'slug');
        $this->assertSame(count($slugs), count(array_unique($slugs)), 'Deux catégories partagent une adresse.');

        foreach ($categories as $category) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $category['slug']);
            $this->assertNotEmpty($category['trades'], "Catégorie sans métier : {$category['name']}");

            $tradeSlugs = array_column($category['trades'], 'slug');
            $this->assertSame(count($tradeSlugs), count(array_unique($tradeSlugs)), "Deux métiers partagent une adresse dans {$category['name']}.");
            foreach ($tradeSlugs as $slug) {
                $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
            }

            $copy = config('service_pages.categories')[$category['name']] ?? null;
            $this->assertNotNull($copy, "Texte manquant pour la catégorie {$category['name']}.");
            $this->assertGreaterThan(60, mb_strlen($copy['intro']));
            $this->assertCount(3, $copy['checks']);
        }

        $this->assertSame('coiffeur-coiffeuse', ServicePageCatalog::slug('Coiffeur/Coiffeuse'));
        $this->assertSame('estheticien', ServicePageCatalog::slug('Esthéticien(ne)'));
        $this->assertSame('bricolage-travaux', ServicePageCatalog::slug(self::CATEGORY));
    }

    public function test_only_a_plain_city_name_becomes_a_city_address(): void
    {
        $this->assertSame('lyon', ServicePageCatalog::citySlug(' Lyon '));
        $this->assertSame('saint-denis', ServicePageCatalog::citySlug('Saint-Denis'));
        $this->assertSame('lhay-les-roses', ServicePageCatalog::citySlug("L'Haÿ-les-Roses"));

        foreach ([null, '', 'Lyon - Villeurbanne', 'Perros Guirec -Lannion', 'Lyon, Bron', 'Paris 15', 'Partout en France et à distance, selon vos besoins'] as $input) {
            $this->assertNull(ServicePageCatalog::citySlug($input), 'Saisie acceptée à tort : '.var_export($input, true));
        }

        $this->assertSame('à Lyon', ServicePageCatalog::inCity('Lyon'));
        $this->assertSame('au Mans', ServicePageCatalog::inCity('Le Mans'));
        $this->assertSame('aux Abymes', ServicePageCatalog::inCity('Les Abymes'));
    }

    public function test_index_and_every_category_page_render_with_one_main_heading(): void
    {
        $categories = ServicePageCatalog::categories();

        $index = $this->get(route('services.index'))->assertOk()
            ->assertSee('<h1>Tous les services</h1>', false)
            ->assertDontSee('<meta name="robots" content="noindex', false);
        $this->assertSame(1, preg_match_all('/<h1\b/i', $index->getContent()));

        foreach ($categories as $category) {
            $index->assertSee('href="'.route('services.category', $category['slug']).'"', false);

            $page = $this->get(route('services.category', $category['slug']))->assertOk()
                ->assertSee('<h1>'.e($category['name']).'</h1>', false)
                ->assertSee('<link rel="canonical" href="'.route('services.category', $category['slug']).'">', false)
                ->assertDontSee('<meta name="robots" content="noindex', false);
            $this->assertSame(1, preg_match_all('/<h1\b/i', $page->getContent()));
        }

        // Tous les métiers d'une catégorie ont une page qui répond.
        $first = $categories[0];
        foreach ($first['trades'] as $trade) {
            $this->get(route('services.trade', [$first['slug'], $trade['slug']]))->assertOk();
        }

        $this->get('/services/categorie-inconnue')->assertNotFound();
        $this->get('/services/'.$first['slug'].'/metier-inconnu')->assertNotFound();
    }

    public function test_a_trade_without_anyone_stays_usable_but_is_not_proposed_to_search_engines(): void
    {
        [$category, $trade] = $this->plumber();
        $url = route('services.trade', [$category['slug'], $trade['slug']]);
        $demandUrl = route('demand.create', ['category' => self::CATEGORY, 'subcategory' => self::TRADE]);

        $page = $this->get($url)->assertOk()
            ->assertSee('<h1>Plombier</h1>', false)
            ->assertSee('<meta name="robots" content="noindex,follow">', false)
            ->assertSee('Aucun prestataire n’est encore inscrit pour ce métier.')
            ->assertSee('href="'.e($demandUrl).'" rel="nofollow"', false)
            ->assertDontSee('application/ld+json', false)
            ->assertDontSee('Prestataires inscrits')
            ->assertDontSee('Offres de service');
        $this->assertSame(1, preg_match_all('/<h1\b/i', $page->getContent()));

        // La catégorie y mène toujours, sans inviter les moteurs à suivre le lien.
        $this->get(route('services.category', $category['slug']))->assertOk()
            ->assertSee('<a class="pk-svc-chip" href="'.$url.'" rel="nofollow">Plombier</a>', false)
            ->assertDontSee('En couleur : des prestataires sont déjà inscrits.');

        $this->get(route('sitemap'))->assertOk()
            ->assertSee('<loc>'.route('services.index').'</loc>', false)
            ->assertSee('<loc>'.route('services.category', $category['slug']).'</loc>', false)
            ->assertDontSee('<loc>'.$url.'</loc>', false);

        $this->assertContains('Disallow: /demande?', array_map('trim', file(public_path('robots.txt'))));
    }

    public function test_trade_and_city_pages_show_the_real_providers_and_offers(): void
    {
        [$category, $trade] = $this->plumber();
        $tradeUrl = route('services.trade', [$category['slug'], $trade['slug']]);
        $lyonUrl = route('services.city', [$category['slug'], $trade['slug'], 'lyon']);
        $toulouseUrl = route('services.city', [$category['slug'], $trade['slug'], 'toulouse']);

        $provider = $this->provider(['name' => 'Camille Martin', 'city' => 'Lyon']);
        $offer = Ad::create([
            'user_id' => User::factory()->create(['is_active' => true])->id,
            'title' => 'Dépannage plomberie en soirée',
            'description' => 'Recherche de fuite et remplacement de robinetterie.',
            'category' => self::TRADE,
            'location' => 'Toulouse',
            'service_type' => 'offre',
            'status' => 'active',
            'visibility' => 'public',
        ]);

        $page = $this->get($tradeUrl)->assertOk()
            ->assertDontSee('<meta name="robots" content="noindex', false)
            ->assertSee('Prestataires inscrits')
            ->assertSee('Camille Martin')
            ->assertSee('href="'.route('profile.public', $provider->id).'"', false)
            ->assertSee('Dépannage plomberie en soirée')
            ->assertSee('href="'.route('ads.show', $offer).'"', false)
            ->assertSee('Par ville')
            ->assertSee('<a class="pk-svc-chip is-on" href="'.$lyonUrl.'">Lyon</a>', false)
            ->assertSee('<a class="pk-svc-chip is-on" href="'.$toulouseUrl.'">Toulouse</a>', false)
            ->assertDontSee('Aucun prestataire n’est encore inscrit');
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $page->getContent());
        // Aucun chiffre affiché : ni note, ni compteur de prestataires.
        $this->assertDoesNotMatchRegularExpression('/\d+\s+(prestataires|profils|avis)/u', strip_tags($page->getContent()));

        $this->get($lyonUrl)->assertOk()
            ->assertSee('<h1>Plombier à Lyon</h1>', false)
            ->assertSee('<link rel="canonical" href="'.$lyonUrl.'">', false)
            ->assertDontSee('<meta name="robots" content="noindex', false)
            ->assertSee('Prestataires inscrits à Lyon')
            ->assertSee('Camille Martin')
            ->assertDontSee('Dépannage plomberie en soirée')
            ->assertSee('href="'.$tradeUrl.'">Toutes les villes</a>', false);

        $this->get($toulouseUrl)->assertOk()
            ->assertSee('Offres de service à Toulouse')
            ->assertSee('Dépannage plomberie en soirée')
            ->assertDontSee('Camille Martin');

        // Une ville sans prestataire ni offre n'a pas de page.
        $this->get(route('services.city', [$category['slug'], $trade['slug'], 'marseille']))->assertNotFound();

        $this->get(route('services.category', $category['slug']))->assertOk()
            ->assertSee('En couleur : des prestataires sont déjà inscrits.')
            ->assertSee('<a class="pk-svc-chip is-on" href="'.$tradeUrl.'">Plombier</a>', false)
            ->assertSee('Camille Martin');

        $this->get(route('sitemap'))->assertOk()
            ->assertSee('<loc>'.$tradeUrl.'</loc>', false)
            ->assertSee('<loc>'.$lyonUrl.'</loc>', false)
            ->assertSee('<loc>'.$toulouseUrl.'</loc>', false);
    }

    public function test_private_inactive_and_internal_accounts_never_appear(): void
    {
        [$category, $trade] = $this->plumber();
        $tradeUrl = route('services.trade', [$category['slug'], $trade['slug']]);

        $this->provider(['name' => 'Profil Privé', 'city' => 'Nantes', 'profile_public' => false]);
        $this->provider(['name' => 'Compte Inactif', 'city' => 'Nantes', 'is_active' => false]);
        $internal = $this->provider(['name' => 'Compte Interne', 'city' => 'Nantes']);
        config(['feed.hidden_author_ids' => [$internal->id]]);

        $this->get($tradeUrl)->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false)
            ->assertDontSee('Profil Privé')
            ->assertDontSee('Compte Inactif')
            ->assertDontSee('Compte Interne');
        $this->get(route('services.city', [$category['slug'], $trade['slug'], 'nantes']))->assertNotFound();

        // Une zone décrite en phrase ne crée pas de page de ville, mais le prestataire figure bien sur le métier.
        $this->provider(['name' => 'Zone Large', 'city' => 'Lyon - Villeurbanne, Bron']);

        $this->get($tradeUrl)->assertOk()
            ->assertDontSee('<meta name="robots" content="noindex', false)
            ->assertSee('Zone Large')
            ->assertDontSee('Par ville');

        $sitemap = $this->get(route('sitemap'))->assertOk()->assertSee('<loc>'.$tradeUrl.'</loc>', false);
        $this->assertStringNotContainsString('<loc>'.$tradeUrl.'/', $sitemap->getContent());
    }

    public function test_homepage_category_cards_lead_to_the_service_pages(): void
    {
        $this->get(route('homepage'))->assertOk()
            ->assertSee('href="'.route('services.category', 'bricolage-travaux').'"', false)
            ->assertSee('href="'.route('services.index').'"', false);
    }

    /** @return array{0: array, 1: array} la catégorie et le métier utilisés par les tests */
    private function plumber(): array
    {
        $category = ServicePageCatalog::findCategory(ServicePageCatalog::slug(self::CATEGORY));
        $this->assertNotNull($category, 'La catégorie de référence a disparu du catalogue.');
        $trade = ServicePageCatalog::findTrade($category, ServicePageCatalog::slug(self::TRADE));
        $this->assertNotNull($trade, 'Le métier de référence a disparu du catalogue.');

        return [$category, $trade];
    }

    private function provider(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'profile_public' => true,
            'is_service_provider' => true,
        ], $attributes));

        UserService::create([
            'user_id' => $user->id,
            'main_category' => self::CATEGORY,
            'subcategory' => self::TRADE,
            'is_active' => true,
        ]);

        return $user;
    }
}
