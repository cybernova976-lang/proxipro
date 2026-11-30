<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\Review;
use App\Models\ServiceOrder;
use App\Support\PublicHomepageSelection;
use App\Support\ServiceSituationCatalog;
use App\Support\TerritoryResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class HomePageController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('feed');
        }

        $serviceCategories = \App\Support\MarketplaceCategoryRegistry::enabledServices();

        try {
            // Une seule requête agrégée remplace une requête par sous-catégorie.
            $countsByCategory = Cache::remember('homepage.category_counts', now()->addMinutes(5), fn () => Ad::query()
                ->inEnabledCategories()
                ->where('status', 'active')
                ->selectRaw('category, COUNT(*) as aggregate')
                ->groupBy('category')
                ->pluck('aggregate', 'category')
            );

            $latestAds = PublicHomepageSelection::showcaseAds();
            $featuredPros = PublicHomepageSelection::featuredProviders()->get();

            $verifiedReviews = Review::query()
                ->whereNotNull('service_order_id')
                ->whereHas('serviceOrder', fn ($query) => $query
                    ->where('status', ServiceOrder::STATUS_COMPLETED)
                    ->where('payment_status', ServiceOrder::PAYMENT_RELEASED))
                ->whereNotNull('comment')
                ->where('comment', '!=', '')
                ->with([
                    'reviewer:id,name,avatar,city',
                    'reviewedUser:id,name,profession',
                    'ad:id,title',
                ])
                ->latest()
                ->take(3)
                ->get();
        } catch (\Throwable $exception) {
            report($exception);
            $countsByCategory = collect();
            $latestAds = collect();
            $featuredPros = collect();
            $verifiedReviews = collect();
        }

        $categoriesWithSubs = collect($serviceCategories)->map(function (array $category, string $name) use ($countsByCategory) {
            $subcategories = collect($category['subcategories'] ?? [])->map(fn (string $subcategory) => [
                'name' => $subcategory,
                'count' => (int) ($countsByCategory[$subcategory] ?? 0),
            ])->values()->all();

            return [
                'icon' => $category['fa_icon'] ?? 'fas fa-briefcase',
                'color' => $category['color'] ?? '#4f46e5',
                'description' => $category['description'] ?? '',
                'subs' => $subcategories,
                'total' => (int) ($countsByCategory[$name] ?? 0)
                    + collect($subcategories)->sum('count'),
            ];
        })->all();

        return view('pages.home', [
            'latestAds' => $latestAds,
            'featuredPros' => $featuredPros,
            'verifiedReviews' => $verifiedReviews,
            'categoriesWithSubs' => $categoriesWithSubs,
        ] + $this->problemPicker($request, $serviceCategories, $featuredPros->isNotEmpty()));
    }

    /**
     * Tuiles « Quel est votre problème ? » et index de la recherche du premier écran.
     * Mêmes situations que l'accueil connecté : elles ouvrent le parcours guidé /demande.
     */
    private function problemPicker(Request $request, array $serviceCategories, bool $hasProviders): array
    {
        try {
            $territory = app(TerritoryResolver::class)->forUser(null, (array) ($request->attributes->get('user_geo') ?? []));
            $catalog = app(ServiceSituationCatalog::class);
            $tiles = $catalog->tiles($territory);
            $situations = $catalog->searchIndex($territory);
        } catch (\Throwable $exception) {
            report($exception);
            $tiles = [];
            $situations = [];
        }

        $trades = [];
        foreach ($serviceCategories as $parent => $data) {
            foreach ((array) ($data['subcategories'] ?? []) as $subcategory) {
                $trades[] = [
                    'label' => (string) $subcategory,
                    'parent' => (string) $parent,
                    'url' => route('demand.create', ['category' => $parent, 'subcategory' => $subcategory]),
                ];
            }
        }

        return [
            'situationTiles' => array_values($tiles),
            'searchConfig' => [
                'situations' => $situations,
                'trades' => $trades,
                'providersUrl' => $hasProviders ? route('feed.professionals') : null,
                'providersLabel' => 'Voir les prestataires',
                'fallbackUrl' => route('demand.create'),
                'fallbackLabel' => 'Je ne trouve pas : décrire mon besoin',
            ],
        ];
    }
}
