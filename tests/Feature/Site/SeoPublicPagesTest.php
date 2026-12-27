<?php

namespace Tests\Feature\Site;

use App\Models\Ad;
use App\Models\User;
use App\Support\MarketplaceGuideCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Référencement des pages publiques : description propre à chaque page,
 * un seul titre principal, données structurées fidèles à ce qui est affiché.
 */
class SeoPublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULT_DESCRIPTION = 'Publiez un besoin, comparez les propositions et trouvez un prestataire près de chez vous.';

    public function test_guides_and_demand_pages_each_have_their_own_description(): void
    {
        $urls = [route('guides.index'), route('demand.create')];
        foreach (MarketplaceGuideCatalog::all() as $guide) {
            $urls[] = route('guides.show', $guide['slug']);
        }

        $descriptions = [];
        foreach ($urls as $url) {
            $description = $this->metaDescription($this->get($url)->assertOk());

            $this->assertNotSame('', $description, "Description absente sur {$url}");
            $this->assertNotSame(self::DEFAULT_DESCRIPTION, $description, "Description par défaut sur {$url}");
            $this->assertLessThanOrEqual(170, mb_strlen($description), "Description trop longue sur {$url}");
            $descriptions[$url] = $description;
        }

        $this->assertSame(
            count($descriptions),
            count(array_unique($descriptions)),
            'Deux pages publiques partagent la même description.'
        );
    }

    public function test_ads_listing_has_exactly_one_main_heading_matching_the_filter(): void
    {
        $default = $this->get(route('ads.index'))->assertOk();
        $this->assertSame(1, preg_match_all('/<h1\b/i', $default->getContent()));
        $default->assertSee('<h1 class="ads-index-title">Offres et demandes de services</h1>', false);

        $offers = $this->get(route('ads.index', ['type' => 'offres']))->assertOk();
        $this->assertSame(1, preg_match_all('/<h1\b/i', $offers->getContent()));
        $offers->assertSee('<h1 class="ads-index-title">Offres de services</h1>', false);

        $this->get(route('ads.index', ['type' => 'demandes']))->assertOk()
            ->assertSee('<h1 class="ads-index-title">Demandes de services</h1>', false);
    }

    public function test_listing_variants_are_kept_away_from_search_engines(): void
    {
        // La liste sans paramètre reste la seule version proposée aux moteurs.
        $main = $this->get(route('ads.index'))->assertOk()
            ->assertDontSee('<meta name="robots" content="noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('ads.index').'">', false);

        // Filtre, tri, page, recherche : même contenu, donc jamais indexé.
        $variants = [
            ['category' => 'Bricolage & Travaux'],
            ['sort' => 'price_low'],
            ['page' => 2],
            ['q' => 'jardin'],
            ['type' => 'offres'],
            ['category' => 'Cours & Formation', 'sort' => 'newest', 'page' => 2],
        ];
        foreach ($variants as $query) {
            $this->get(route('ads.index', $query))->assertOk()
                ->assertSee('<meta name="robots" content="noindex,follow">', false)
                ->assertSee('<link rel="canonical" href="'.route('ads.index').'">', false);
        }

        // Les filtres fonctionnent sans script et ne multiplient plus les liens explorables.
        preg_match_all('/<a\b[^>]*href="[^"]*[?;&](?:category|sort|urgent)=[^"]*"[^>]*>/', $main->getContent(), $links);
        $this->assertSame([], $links[0]);
        $main->assertSee('type="submit" name="category"', false)
            ->assertSee('name="sort" value="price_low"', false);
        $this->get(route('ads.index', ['category' => 'Bricolage & Travaux', 'page' => 3, 'sort' => 'price_low']))
            ->assertOk()->assertSee('type="hidden" name="category" value="Bricolage &amp; Travaux"', false)
            ->assertSee('type="hidden" name="sort" value="price_low"', false)
            ->assertDontSee('type="hidden" name="page"', false);

        // Et le fichier robots.txt interdit de les explorer, sans fermer /ads ni les fiches.
        $rules = array_map('trim', file(public_path('robots.txt')));
        $this->assertContains('Disallow: /ads?', $rules);
        $this->assertContains('Disallow: /annonces?', $rules);
        $this->assertNotContains('Disallow: /ads', $rules);
        $this->assertNotContains('Disallow: /ads/', $rules);
    }

    public function test_public_offer_describes_the_service_with_its_displayed_price(): void
    {
        $owner = User::factory()->create(['name' => 'Camille Martin', 'is_active' => true, 'profile_public' => true]);
        $ad = $this->offer($owner, [
            'title' => 'Taille de haies </script><b>soignée</b>',
            'description' => '<p>Taille de haies & entretien du jardin.</p>',
            'price' => 25,
            'price_type' => 'hourly',
        ]);

        $response = $this->get(route('ads.show', $ad))->assertOk();
        $data = $this->structuredData($response);

        $this->assertNotNull($data, 'Données structurées absentes sur une offre publique.');
        $this->assertSame('https://schema.org', $data['@context']);

        $breadcrumb = $this->node($data, 'BreadcrumbList');
        $this->assertSame(['Accueil', 'Annonces', $ad->title], array_column($breadcrumb['itemListElement'], 'name'));
        $this->assertSame(route('ads.show', $ad), $breadcrumb['itemListElement'][2]['item']);

        $service = $this->node($data, 'Service');
        $this->assertSame($ad->title, $service['name']);
        $this->assertSame('Taille de haies & entretien du jardin.', $service['description']);
        $this->assertSame('Jardinier', $service['serviceType']);
        $this->assertSame('Mamoudzou', $service['areaServed']['name']);
        $this->assertSame('Camille Martin', $service['provider']['name']);
        $this->assertSame(route('profile.public', $owner->id), $service['provider']['url']);
        $this->assertSame('25.00', $service['offers']['price']);
        $this->assertSame('EUR', $service['offers']['priceCurrency']);
        $this->assertSame('HUR', $service['offers']['priceSpecification']['unitCode']);

        // Le titre saisi par le membre ne doit pas pouvoir fermer la balise.
        $this->assertSame(1, substr_count($response->getContent(), '<script type="application/ld+json">'));
        $this->assertStringNotContainsString('</script><b>soignée', $this->rawStructuredData($response));
    }

    public function test_structured_data_never_states_a_price_or_a_service_that_is_not_shown(): void
    {
        $owner = User::factory()->create(['is_active' => true, 'profile_public' => false]);

        // Offre « à négocier » : le service est décrit, sans aucun montant.
        $negotiable = $this->offer($owner, ['price' => null, 'price_type' => 'negotiable']);
        $service = $this->node($this->structuredData($this->get(route('ads.show', $negotiable))->assertOk()), 'Service');
        $this->assertArrayNotHasKey('offers', $service);
        // Profil non public : pas de lien vers ce profil.
        $this->assertArrayNotHasKey('url', $service['provider']);

        // Demande : seul le fil d'Ariane est transmis.
        $demand = $this->offer($owner, ['service_type' => 'demande', 'title' => 'Cherche un jardinier']);
        $data = $this->structuredData($this->get(route('ads.show', $demand))->assertOk());
        $this->assertSame(['BreadcrumbList'], array_column($data['@graph'], '@type'));

        // Annonce non publique : rien n'est transmis.
        $negotiable->update(['visibility' => 'pro_targeted']);
        $this->assertNull($this->structuredData($this->get(route('ads.show', $negotiable))->assertOk()));
    }

    public function test_public_profile_is_described_without_any_rating(): void
    {
        $provider = User::factory()->create([
            'name' => 'Camille Martin',
            'is_active' => true,
            'profile_public' => true,
            'is_service_provider' => true,
            'profession' => 'Plombier',
            'city' => 'Mamoudzou',
            'country' => 'Mayotte',
            'bio' => 'Dépannage et installation sanitaire.',
        ]);

        $response = $this->get(route('profile.public', $provider->id))->assertOk();
        $data = $this->structuredData($response);

        $this->assertNotNull($data, 'Données structurées absentes sur un profil public.');
        $this->assertSame('ProfilePage', $data['@type']);
        $this->assertSame(route('profile.public', $provider->id), $data['url']);
        $this->assertSame('Person', $data['mainEntity']['@type']);
        $this->assertSame('Camille Martin', $data['mainEntity']['name']);
        $this->assertSame('Plombier', $data['mainEntity']['jobTitle']);
        $this->assertSame('Dépannage et installation sanitaire.', $data['mainEntity']['description']);
        $this->assertSame('Mamoudzou', $data['mainEntity']['address']['addressLocality']);
        $this->assertArrayNotHasKey('image', $data['mainEntity']);

        // Aucun chiffre inventé : pas de note tant qu'elle n'est pas mesurée et affichée.
        $raw = $this->rawStructuredData($response);
        $this->assertStringNotContainsString('aggregateRating', $raw);
        $this->assertStringNotContainsString('ratingValue', $raw);
    }

    private function offer(User $owner, array $overrides = []): Ad
    {
        return Ad::create(array_merge([
            'user_id' => $owner->id,
            'title' => 'Entretien de jardin',
            'description' => 'Tonte, taille et entretien courant.',
            'category' => 'Jardinier',
            'location' => 'Mamoudzou',
            'service_type' => 'offre',
            'status' => 'active',
            'visibility' => 'public',
        ], $overrides));
    }

    private function metaDescription(TestResponse $response): string
    {
        preg_match('/<meta name="description" content="([^"]*)">/', $response->getContent(), $matches);

        return html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function rawStructuredData(TestResponse $response): string
    {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $matches);

        return $matches[1] ?? '';
    }

    private function structuredData(TestResponse $response): ?array
    {
        $raw = $this->rawStructuredData($response);

        return $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    private function node(array $data, string $type): array
    {
        $node = collect($data['@graph'] ?? [])->firstWhere('@type', $type);
        $this->assertNotNull($node, "Bloc {$type} absent des données structurées.");

        return $node;
    }
}
