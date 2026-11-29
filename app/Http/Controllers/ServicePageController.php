<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\User;
use App\Services\ServicePageDirectory;
use App\Support\SeoStructuredData;
use App\Support\ServicePageCatalog;
use Illuminate\Support\Collection;

/**
 * Pages publiques « Services » : catégories, métiers et métier + ville.
 *
 * Une page de métier existe toujours, pour qu'un visiteur puisse y décrire son
 * besoin ; elle n'est proposée aux moteurs de recherche que si un prestataire
 * ou une offre y figure. Une page métier + ville n'existe que dans ce cas.
 */
class ServicePageController extends Controller
{
    public function __construct(private ServicePageDirectory $directory) {}

    public function index()
    {
        return view('services.index', [
            'categories' => ServicePageCatalog::categories(),
            'steps' => config('service_pages.steps', []),
            'structuredData' => SeoStructuredData::forBreadcrumb([
                ['Accueil', route('homepage')],
                ['Services', route('services.index')],
            ]),
        ]);
    }

    public function category(string $category)
    {
        $category = ServicePageCatalog::findCategory($category) ?? abort(404);
        $tradeNames = array_column($category['trades'], 'name');
        $supply = $this->directory->supply($tradeNames);

        // Les métiers qui ont quelqu'un à montrer passent en premier.
        $trades = collect($category['trades'])
            ->map(fn (array $trade) => $trade + ['hasSupply' => isset($supply[$trade['name']])])
            ->sortByDesc('hasSupply')
            ->values();

        return view('services.category', [
            'category' => $category,
            'copy' => $this->copy($category['name']),
            'trades' => $trades,
            'providers' => $this->directory->providers($tradeNames, null, 6),
            'offers' => $this->directory->offers([...$tradeNames, $category['name']], null, 6),
            'steps' => config('service_pages.steps', []),
            'structuredData' => SeoStructuredData::forBreadcrumb([
                ['Accueil', route('homepage')],
                ['Services', route('services.index')],
                [$category['name'], route('services.category', $category['slug'])],
            ]),
        ]);
    }

    public function trade(string $category, string $trade, ?string $city = null)
    {
        $category = ServicePageCatalog::findCategory($category) ?? abort(404);
        $trade = ServicePageCatalog::findTrade($category, $trade) ?? abort(404);

        $providers = $this->directory->providers([$trade['name']]);
        $offers = $this->directory->offers([$trade['name']]);
        $cities = $this->cities($providers, $offers);
        $cityName = null;

        if ($city !== null) {
            // Une ville sans prestataire ni offre n'a pas de page.
            abort_unless(isset($cities[$city]), 404);
            $cityName = $cities[$city];
            $providers = $providers
                ->filter(fn (User $user) => ServicePageCatalog::citySlug($user->city) === $city)
                ->values();
            $offers = $offers
                ->filter(fn (Ad $ad) => ServicePageCatalog::citySlug($ad->city ?: $ad->location) === $city)
                ->values();
        }

        $tradeUrl = route('services.trade', [$category['slug'], $trade['slug']]);
        $breadcrumb = [
            ['Accueil', route('homepage')],
            ['Services', route('services.index')],
            [$category['name'], route('services.category', $category['slug'])],
            [$trade['name'], $tradeUrl],
        ];
        if ($cityName !== null) {
            $breadcrumb[] = [$cityName, route('services.city', [$category['slug'], $trade['slug'], $city])];
        }

        $supply = $this->directory->supply(array_column($category['trades'], 'name'));

        return view('services.trade', [
            'category' => $category,
            'trade' => $trade,
            'copy' => $this->copy($category['name']),
            'providers' => $providers,
            'offers' => $offers,
            'cities' => $cities,
            'citySlug' => $city,
            'cityName' => $cityName,
            'hasSupply' => $providers->isNotEmpty() || $offers->isNotEmpty(),
            'siblings' => collect($category['trades'])
                ->reject(fn (array $other) => $other['slug'] === $trade['slug'])
                ->map(fn (array $other) => $other + ['hasSupply' => isset($supply[$other['name']])])
                ->sortByDesc('hasSupply')
                ->values(),
            'breadcrumb' => $breadcrumb,
            'steps' => config('service_pages.steps', []),
            'structuredData' => SeoStructuredData::forBreadcrumb($breadcrumb),
        ]);
    }

    /**
     * Villes où figure au moins un prestataire ou une offre du métier.
     *
     * @return array<string, string> adresse de la ville => nom affiché
     */
    private function cities(Collection $providers, Collection $offers): array
    {
        $cities = [];

        foreach ($providers as $user) {
            $this->addCity($cities, $user->city);
        }
        foreach ($offers as $ad) {
            $this->addCity($cities, $ad->city ?: $ad->location);
        }

        asort($cities, SORT_NATURAL | SORT_FLAG_CASE);

        return $cities;
    }

    private function addCity(array &$cities, ?string $city): void
    {
        $slug = ServicePageCatalog::citySlug($city);
        if ($slug !== null && ! isset($cities[$slug])) {
            $cities[$slug] = trim(preg_replace('/\s+/u', ' ', (string) $city));
        }
    }

    /** @return array{intro: string, checks: list<string>} */
    private function copy(string $categoryName): array
    {
        $default = config('service_pages.default', ['intro' => '', 'checks' => []]);

        return array_merge($default, config('service_pages.categories', [])[$categoryName] ?? []);
    }
}
