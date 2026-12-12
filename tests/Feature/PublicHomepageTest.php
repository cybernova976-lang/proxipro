<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\ProfessionalRealization;
use App\Models\Review;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicHomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_homepage_prioritizes_actions_without_activity_counters(): void
    {
        $response = $this->get(route('homepage'))->assertOk()
            ->assertSee('Décrivez votre besoin,')
            ->assertSee('De quoi avez-vous besoin ?')
            ->assertSee('Décrire mon besoin')
            ->assertSee('Protégé par Prokejem')
            ->assertSee('href="'.route('demand.create', ['situation' => 'fuite-eau']).'"', false)
            ->assertSee(route('demand.create'), false)
            ->assertSee(route('register'), false)
            ->assertSee('Explorer tous les services')
            ->assertDontSee('Professionnels inscrits')
            ->assertDontSee('Annonces actives')
            ->assertDontSee('Membres actifs')
            ->assertDontSee('data-count', false)
            ->assertDontSee('counterObserver', false)
            ->assertDontSee('Réponse rapide')
            ->assertDontSee('de nouveaux clients chaque jour')
            ->assertDontSee('Des prestataires à découvrir')
            ->assertDontSee('Besoins et services récents');

        $this->assertArrayNotHasKey('totalUsers', $response->viewData());
        $this->assertFalse(Cache::has('homepage.stats'));
    }

    public function test_public_showcase_precedes_categories_with_member_ads_and_complete_providers(): void
    {
        $attributes = [
            'user_type' => 'particulier',
            'is_service_provider' => true,
            'profile_public' => true,
            'is_active' => true,
            'profession' => 'Plombier',
            'city' => 'Mamoudzou',
            'avatar' => 'avatars/provider.jpg',
            'bio' => 'Je présente mes services de plomberie, mes compétences et les interventions que je réalise.',
        ];
        $provider = User::factory()->create($attributes);
        User::factory()->create(array_merge($attributes, ['profile_public' => false]));
        User::factory()->create(array_merge($attributes, ['is_active' => false]));
        User::factory()->create(array_merge($attributes, ['is_service_provider' => false]));

        foreach (range(1, 5) as $number) {
            Ad::create([
                'user_id' => $provider->id,
                'title' => "Service test $number",
                'description' => 'Présentation détaillée du service de plomberie et des interventions proposées.',
                'category' => 'Plombier',
                'location' => 'Mamoudzou',
                'service_type' => 'offre',
                'status' => 'active',
                'visibility' => 'public',
            ]);
        }

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('featuredPros', fn ($profiles) => $profiles->modelKeys() === [$provider->id])
            ->assertViewHas('latestAds', fn ($ads) => $ads->count() === 2)
            ->assertSeeInOrder([
                'De quoi avez-vous besoin ?',
                'Découvrez les annonces des membres',
                'De la demande au choix du prestataire',
                'Des prestataires à découvrir',
                'Explorez les services',
            ])
            ->assertSee(route('profile.public', $provider), false);
    }

    public function test_signed_in_users_still_reach_their_feed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('homepage'))
            ->assertRedirect(route('feed'));
    }

    public function test_guest_discovery_has_server_rendered_seo_and_one_clear_gesture(): void
    {
        $response = $this->get(route('homepage'))->assertOk()
            ->assertSee('<meta name="description"', false)
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('id="pkSearchForm" role="search" action="'.route('demand.create').'"', false)
            ->assertSee('id="pkSearchConfig"', false)
            ->assertSee('js/pk-search.js', false)
            ->assertSee('Devenir prestataire')
            ->assertSee('Créer mon profil prestataire')
            ->assertSee('De la demande au choix du prestataire')
            ->assertDontSee('Je cherche un service')
            ->assertSee('aria-label="Choisir mon parcours" hidden', false)
            ->assertSee('Quelques réponses, tout simplement.')
            ->assertSee('Combien coûte un profil prestataire ?')
            ->assertSee('Y a-t-il des prestataires dans ma ville ?')
            ->assertSee('Tout membre connecté, particulier ou professionnel, peut créer 2 devis et 2 factures sans frais ni justificatif')
            ->assertSee('obtenu gratuitement après l’examen de votre pièce d’identité')
            ->assertDontSee('vérification d’identité payante')
            ->assertDontSee('réservés aux professionnels qui remplissent');

        $this->assertSame(1, substr_count($response->getContent(), '<h1 '));
        // Le texte tapé dans la recherche ne part jamais dans une adresse : le champ n'a pas d'attribut name.
        $this->assertMatchesRegularExpression('/<input id="pkSearchField" type="search"(?![^>]*\sname=)[^>]*>/', $response->getContent());
        // Aucun style ni script en ligne dans la vue : tout vit dans public/css et public/js.
        foreach (glob(resource_path('views/pages/partials/home-*.blade.php')) + [999 => resource_path('views/pages/home.blade.php')] as $file) {
            $this->assertStringNotContainsString('<style', file_get_contents($file), basename($file));
            $this->assertLessThanOrEqual(200, count(file($file)), basename($file));
        }
        // Un seul bouton plein sur le premier écran.
        $this->assertSame(1, substr_count($response->getContent(), 'class="ph-btn"'));
    }

    public function test_homepage_does_not_promote_expired_or_nonpublic_ads_or_inactive_owners(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $attributes = [
            'user_id' => $owner->id,
            'title' => 'Annonce visible',
            'description' => 'Présentation détaillée du service et des interventions proposées.',
            'category' => 'Plombier',
            'location' => 'Mamoudzou',
            'service_type' => 'offre',
            'status' => 'active',
            'visibility' => 'public',
        ];
        $publicAd = Ad::create($attributes);
        Ad::create(array_merge($attributes, ['title' => 'Annonce expirée', 'expires_at' => now()->subDay()]));
        Ad::create(array_merge($attributes, ['title' => 'Annonce privée', 'visibility' => 'private']));
        Ad::create(array_merge($attributes, ['title' => 'Annonce suspendue', 'status' => 'inactive']));
        $inactive = User::factory()->create(['is_active' => false]);
        Ad::create(array_merge($attributes, ['title' => 'Compte inactif', 'user_id' => $inactive->id]));

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$publicAd->id])
            ->assertSee('Annonce visible')
            ->assertDontSee('Annonce expirée')
            ->assertDontSee('Annonce privée')
            ->assertDontSee('Annonce suspendue')
            ->assertDontSee('Compte inactif');
    }

    public function test_showcase_keeps_active_publications_without_hiding_dates_or_reclassifying_them(): void
    {
        $this->travelTo(now()->startOfSecond());
        $owner = User::factory()->create(['is_active' => true]);
        $boundary = $this->createShowcaseAd($owner, ['created_at' => now()->subDays(30), 'service_type' => 'demande']);
        $old = $this->createShowcaseAd($owner, ['created_at' => now()->subDays(30)->subSecond(), 'service_type' => 'demande']);
        $future = $this->createShowcaseAd($owner, ['created_at' => now()->addDay()]);
        $offer = $this->createShowcaseAd($owner, ['created_at' => now()->subDay(), 'service_type' => 'offre']);
        $request = $this->createShowcaseAd($owner, ['created_at' => now(), 'service_type' => 'demande']);

        $response = $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$request->id, $offer->id, $boundary->id]);

        $this->assertSame(['demande', 'offre', 'demande'], $response->viewData('latestAds')->pluck('service_type')->all());
        $this->assertSame('demande', $request->fresh()->service_type);
        $this->assertSame('offre', $offer->fresh()->service_type);

        $offer->update(['status' => 'inactive']);
        $request->update(['status' => 'inactive']);
        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$boundary->id, $old->id]);

        $this->assertDatabaseHas('ads', ['id' => $old->id, 'status' => 'active']);
        $this->assertDatabaseHas('ads', ['id' => $future->id, 'status' => 'active']);
    }

    public function test_incomplete_or_unlocated_publications_are_not_used_to_fill_the_homepage(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $valid = $this->createShowcaseAd($owner);
        foreach ([
            ['title' => '   '],
            ['description' => 'Trop court'],
            ['city' => ' ', 'location' => '   '],
            ['service_type' => 'incorrect'],
        ] as $overrides) {
            $this->createShowcaseAd($owner, $overrides);
        }

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$valid->id]);
    }

    public function test_featured_profiles_require_a_real_presentation_and_public_work_but_do_not_judge_display_names(): void
    {
        $valid = $this->createShowcaseProvider(['name' => 'ATELIER CYBER NOVA']);
        $this->createShowcaseAd($valid);
        foreach ([
            ['avatar' => null],
            ['avatar' => '   '],
            ['bio' => str_repeat('é', 39)],
            ['profession' => '   '],
            ['city' => ' '],
            ['is_active' => false],
            ['profile_public' => false],
            ['is_service_provider' => false],
        ] as $overrides) {
            $provider = $this->createShowcaseProvider($overrides);
            $this->createShowcaseAd($provider);
        }

        $withoutPublicWork = $this->createShowcaseProvider();
        $onlyRequest = $this->createShowcaseProvider();
        $this->createShowcaseAd($onlyRequest, ['service_type' => 'demande']);
        foreach ([
            ['visibility' => 'private'],
            ['status' => 'inactive'],
            ['expires_at' => now()->subDay()],
        ] as $overrides) {
            $provider = $this->createShowcaseProvider();
            $this->createShowcaseAd($provider, $overrides);
        }

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('featuredPros', fn ($profiles) => $profiles->modelKeys() === [$valid->id])
            ->assertSee('ATELIER CYBER NOVA');

        $this->assertTrue($withoutPublicWork->fresh()->profile_public);
        $this->assertTrue($onlyRequest->fresh()->is_service_provider);
        $this->assertSame('ATELIER CYBER NOVA', $valid->fresh()->name);
    }

    public function test_four_complete_profiles_with_realizations_can_be_featured_without_an_offer_or_an_invented_badge(): void
    {
        $providers = collect(range(1, 5))->map(function () {
            $provider = $this->createShowcaseProvider([
                'profession' => 'Réparateur de machines anciennes',
                'bio' => str_repeat('é', 40),
            ]);
            ProfessionalRealization::create(['user_id' => $provider->id, 'photo_path' => 'realizations/work.jpg']);

            return $provider;
        });
        $verified = $providers->last();
        $verified->forceFill(['identity_verified' => true])->save();
        $emptyWork = $this->createShowcaseProvider();
        ProfessionalRealization::create(['user_id' => $emptyWork->id, 'photo_path' => '   ']);

        $response = $this->get(route('homepage'))->assertOk()
            ->assertViewHas('featuredPros', fn ($profiles) => $profiles->modelKeys() === [
                $verified->id, $providers[0]->id, $providers[1]->id, $providers[2]->id,
            ]);
        $this->assertSame(1, substr_count($response->getContent(), 'Profil vérifié</span>'));

        $this->assertFalse($response->viewData('featuredPros')[1]->identity_verified);
        $this->assertSame(0, $response->viewData('featuredPros')[1]->verified_reviews_count);
    }

    public function test_a_complete_provider_with_an_older_active_offer_remains_discoverable_without_promoting_it_as_recent(): void
    {
        $provider = $this->createShowcaseProvider();
        $oldOffer = $this->createShowcaseAd($provider, ['created_at' => now()->subMonths(3)]);

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('featuredPros', fn ($profiles) => $profiles->modelKeys() === [$provider->id])
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$oldOffer->id])
            ->assertSee(route('profile.public', $provider), false)
            ->assertDontSee('Besoins et services récents');

        $this->assertSame('active', $oldOffer->fresh()->status);
        $this->assertTrue($oldOffer->fresh()->created_at->lt(now()->subDays(30)));
    }

    public function test_explicit_title_type_conflicts_are_skipped_before_the_two_card_limit_without_rewriting_publications(): void
    {
        $this->travelTo(now()->startOfSecond());
        $owner = User::factory()->create(['is_active' => true]);
        $offer = $this->createShowcaseAd($owner, [
            'title' => 'Montage de meubles à domicile',
            'created_at' => now()->subMinutes(4),
        ]);
        $request = $this->createShowcaseAd($owner, [
            'title' => 'Cherche serrurier disponible',
            'service_type' => 'demande',
            'created_at' => now()->subMinutes(3),
        ]);
        $ambiguousRequest = $this->createShowcaseAd($owner, [
            'title' => 'Serrurier disponible',
            'service_type' => 'demande',
            'created_at' => now()->subMinutes(2),
        ]);
        $proposedService = $this->createShowcaseAd($owner, [
            'title' => 'JE PROPOSE MES SERVICES',
            'service_type' => 'demande',
            'created_at' => now()->subMinute(),
        ]);
        $ambiguousOffer = $this->createShowcaseAd($owner, [
            'title' => 'RECHERCHE ÉLECTRICIEN DISPONIBLE',
            'service_type' => 'offre',
            'created_at' => now(),
        ]);

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$request->id, $offer->id]);

        $this->assertDatabaseHas('ads', ['id' => $ambiguousRequest->id, 'title' => 'Serrurier disponible', 'service_type' => 'demande', 'status' => 'active']);
        $this->assertDatabaseHas('ads', ['id' => $proposedService->id, 'service_type' => 'demande', 'visibility' => 'public']);
        $this->assertDatabaseHas('ads', ['id' => $ambiguousOffer->id, 'title' => 'RECHERCHE ÉLECTRICIEN DISPONIBLE', 'service_type' => 'offre']);
    }

    public function test_a_service_offer_can_address_a_need_when_its_title_explicitly_proposes_services(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $offer = $this->createShowcaseAd($owner, [
            'title' => 'Besoin d’aide ? Je propose mes services',
            'service_type' => 'offre',
        ]);

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$offer->id]);
    }

    public function test_explicit_description_type_conflicts_are_skipped_without_rewriting_member_data(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $actualOffer = $this->createShowcaseAd($owner, ['description' => 'Je réalise tous vos travaux d’ordre électrique.']);
        $actualDemand = $this->createShowcaseAd($owner, [
            'title' => 'Besoin de réparer mon éclairage', 'service_type' => 'demande',
            'description' => 'L’éclairage de la cuisine ne fonctionne plus depuis hier.',
            'created_at' => now()->subMonths(3),
        ]);
        $misclassifiedOffer = $this->createShowcaseAd($owner, [
            'title' => 'Fuite sur le robinet de douche',
            'description' => 'j’ai une fuite d’eau sur le robinet de douche',
        ]);
        $misclassifiedDemand = $this->createShowcaseAd($owner, [
            'title' => 'RECHERCHE PEINTRE', 'service_type' => 'demande',
            'description' => 'J’intervient dans tous ce qui est PEINTURE',
        ]);

        $this->get(route('homepage'))->assertOk()
            ->assertViewHas('latestAds', fn ($ads) => $ads->modelKeys() === [$actualOffer->id, $actualDemand->id]);
        $this->assertDatabaseHas('ads', ['id' => $misclassifiedOffer->id, 'service_type' => 'offre', 'visibility' => 'public']);
        $this->assertDatabaseHas('ads', ['id' => $misclassifiedDemand->id, 'service_type' => 'demande', 'status' => 'active']);
    }

    public function test_each_type_gets_two_places_even_when_many_offers_are_newer(): void
    {
        $owner = User::factory()->create(['name' => 'Atelier du quartier', 'is_active' => true]);
        foreach (range(1, 6) as $index) {
            $this->createShowcaseAd($owner, ['created_at' => now()->subMinutes($index)]);
        }
        foreach (range(1, 3) as $index) {
            $this->createShowcaseAd($owner, [
                'title' => 'Besoin d’aide pour une fuite', 'service_type' => 'demande',
                'created_at' => now()->subDays($index), 'price_type' => 'fixed', 'price' => 150,
            ]);
        }

        $response = $this->get(route('homepage'))->assertOk();
        $publications = $response->viewData('latestAds');
        $this->assertCount(4, $publications);
        $this->assertCount(2, $publications->where('service_type', 'offre'));
        $this->assertCount(2, $publications->where('service_type', 'demande'));
        $response->assertSee('Présentation détaillée du service de plomberie')
            ->assertSee('Mamoudzou')->assertSee('150 €')->assertSee('Atelier du quartier')
            ->assertSee('Demande de service')->assertSee('Proposer mon aide')
            ->assertDontSee('Exemple illustratif')->assertDontSee('Pour en savoir plus');
        foreach ($publications as $ad) {
            $response->assertSee(route('login', ['continue' => 'ad', 'ad' => $ad->id]));
        }
        $this->assertDatabaseCount('ads', 9);
    }

    public function test_member_photos_are_used_and_missing_photos_have_an_explicit_placeholder(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $this->createShowcaseAd($owner, ['photos' => [null, ' ', 'ads/first-photo.jpg', 'ads/second-photo.jpg']]);
        $this->createShowcaseAd($owner, ['photos' => []]);

        $response = $this->get(route('homepage'))->assertOk()
            ->assertSee('src="'.storage_url('ads/first-photo.jpg').'"', false)
            ->assertDontSee('src="'.storage_url('ads/second-photo.jpg').'"', false)
            ->assertSee('2 photos')->assertSee('Photo non fournie')->assertSee('Photo indisponible');
        $this->assertSame(1, substr_count($response->getContent(), 'data-publication-image>'));
    }

    public function test_home_reviews_require_public_participants_of_a_completed_and_released_order(): void
    {
        $provider = $this->createShowcaseProvider();
        $buyer = User::factory()->create(['profile_public' => true, 'is_active' => true]);
        $ad = $this->createShowcaseAd($provider);
        $order = ServiceOrder::create([
            'order_number' => 'PUBLIC-TEST-1', 'ad_id' => $ad->id, 'buyer_id' => $buyer->id,
            'seller_id' => $provider->id, 'amount' => 80, 'status' => ServiceOrder::STATUS_COMPLETED,
            'payment_status' => ServiceOrder::PAYMENT_PAID,
        ]);
        $review = Review::create([
            'reviewer_id' => $buyer->id, 'reviewed_user_id' => $provider->id, 'ad_id' => $ad->id,
            'service_order_id' => $order->id, 'rating' => 4, 'comment' => 'La fuite est réparée.',
        ]);
        $this->get(route('homepage'))->assertOk()->assertDontSee($review->comment);
        $order->update(['payment_status' => ServiceOrder::PAYMENT_RELEASED]);
        $this->get(route('homepage'))->assertOk()->assertSee($review->comment)->assertSee('Client ·');
        $buyer->update(['profile_public' => false]);
        $this->get(route('homepage'))->assertOk()->assertDontSee($review->comment);
        $stranger = User::factory()->create(['profile_public' => true, 'is_active' => true]);
        $review->update(['reviewer_id' => $stranger->id]);
        $this->get(route('homepage'))->assertOk()->assertDontSee($review->comment);
    }

    public function test_rates_are_consistent_and_work_is_visible_only_for_public_profiles(): void
    {
        $provider = $this->createShowcaseProvider(['hourly_rate' => 32.5, 'show_hourly_rate' => true]);
        ProfessionalRealization::create(['user_id' => $provider->id, 'photo_path' => 'realizations/project.jpg']);

        $this->get(route('homepage'))->assertOk()
            ->assertSee('32,50 €/h')->assertSee(storage_url('realizations/project.jpg'), false)
            ->assertSee('1 réalisation');
        $this->get(route('providers.index'))->assertOk()->assertSee('32,50');
        $this->get(route('profile.public', $provider))->assertOk()->assertSee('32,50 €/h');
        $provider->update(['show_hourly_rate' => false]);
        foreach (['homepage', 'providers.index', 'profile.public'] as $page) {
            $this->get(route($page, $page === 'profile.public' ? $provider : []))->assertOk()->assertDontSee('32,50');
        }
        $provider->update(['profile_public' => false]);
        $this->get(route('homepage'))->assertOk()->assertDontSee('realizations/project.jpg');
    }

    private function createShowcaseProvider(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'user_type' => 'particulier',
            'is_service_provider' => true,
            'profile_public' => true,
            'is_active' => true,
            'profession' => 'Plombier',
            'city' => 'Mamoudzou',
            'avatar' => 'avatars/provider.jpg',
            'bio' => 'Je présente mes services de plomberie, mes compétences et les interventions que je réalise.',
        ], $overrides));
    }

    private function createShowcaseAd(User $owner, array $overrides = []): Ad
    {
        $ad = new Ad;
        $ad->forceFill(array_merge([
            'user_id' => $owner->id,
            'title' => 'Intervention de plomberie',
            'description' => 'Présentation détaillée du service de plomberie et des interventions proposées.',
            'category' => 'Plombier',
            'location' => 'Mamoudzou',
            'service_type' => 'offre',
            'status' => 'active',
            'visibility' => 'public',
        ], $overrides));
        $ad->save();

        return $ad;
    }

    public function test_a_visitor_has_a_single_identify_button_that_opens_login_and_registration(): void
    {
        $login = 'href="'.route('login').'" class="pk-ident__btn">Connexion</a>';
        $register = 'href="'.route('register').'" class="pk-ident__btn pk-ident__btn--soft">Inscription</a>';

        // Accueil : le logo complet (symbole et nom), un seul bouton, puis le menu.
        $this->get('/')->assertOk()
            ->assertSee('css/header-guest.css', false)
            ->assertSee('js/guest-identify.js', false)
            ->assertSeeInOrder(['class="ph-logo"', 'prokejem-logo-transparent.png', '<details class="pk-ident" data-guest-auth>', 'class="pk-ident__toggle">S\'identifier</summary>', $login, $register, 'id="navBurger"'], false)
            ->assertDontSee('ph-top__register', false)
            ->assertDontSee('ph-logo__symbol', false);

        // Autres pages publiques (gabarit principal) : même bouton, et le nom reste écrit sur téléphone.
        $this->get(route('ads.index'))->assertOk()
            ->assertSee('css/header-guest.css', false)
            ->assertSee('<span class="brand-text brand-text--guest">'.config('app.name').'</span>', false)
            ->assertSeeInOrder(['data-guest-auth', 'class="pk-ident__toggle">S\'identifier</summary>', $login, $register], false);

        // Un membre connecté ne le voit pas.
        $this->actingAs(User::factory()->create())->get(route('ads.index'))->assertOk()
            ->assertDontSee('data-guest-auth', false)
            ->assertDontSee('css/header-guest.css', false)
            ->assertSee('<span class="brand-text d-none d-sm-inline">', false);
    }

    public function test_install_the_application_is_always_offered_next_to_the_share_button(): void
    {
        $html = $this->get('/')->assertOk()
            // Menu mobile, puis pied de page : à chaque fois juste après « Partager ».
            ->assertSeeInOrder(['id="mobileMenu"', 'data-site-share-trigger', 'data-pwa-install-trigger><i class="fas fa-download" aria-hidden="true"></i>Installer l\'application</button>'], false)
            ->assertSeeInOrder(['class="ph-footer__actions"', 'data-site-share-trigger', 'data-pwa-install-trigger><i class="fas fa-download" aria-hidden="true"></i>Installer l\'application</button>'], false)
            // Toujours visible : aucun des deux boutons n'attend le feu vert du navigateur.
            ->assertDontSee('data-pwa-install-trigger hidden', false)
            // Sans installation directe, le bouton explique comment faire, iPhone ou non.
            ->assertSee('data-pwa-help="ios"', false)
            ->assertSee('data-pwa-help="other" hidden', false)
            ->assertSee('Si Prokejem est déjà installée, vous la trouverez sur votre écran d’accueil.')
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-pwa-install-trigger>'));
    }
}
