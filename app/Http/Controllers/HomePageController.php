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
            $countsByCategory = Cache::remember('homepage.public_category_counts', now()->addMinutes(5), fn () => Ad::marketplaceActive()
                ->excludingHiddenAuthors()->serviceListings()->where('visibility', 'public')
                ->whereHas('user', fn ($query) => $query->where('is_active', true))
                ->selectRaw('category, COUNT(*) as aggregate')
                ->groupBy('category')
                ->pluck('aggregate', 'category')
            );

            $latestAds = PublicHomepageSelection::showcaseAds();
            $featuredPros = PublicHomepageSelection::featuredProviders()->get();

            $publicMember = fn ($query) => $query->withoutInvisibleAdmins()->where('is_active', true)
                ->where('profile_public', true)->whereNotIn('id', Ad::hiddenAuthorIds());
            $verifiedReviews = Review::query()
                ->whereNotNull('service_order_id')
                ->whereHas('serviceOrder', fn ($query) => $query
                    ->where('status', ServiceOrder::STATUS_COMPLETED)
                    ->where('payment_status', ServiceOrder::PAYMENT_RELEASED)
                    ->where(fn ($pair) => $pair
                        ->where(fn ($buyer) => $buyer->whereColumn('buyer_id', 'reviews.reviewer_id')
                            ->whereColumn('seller_id', 'reviews.reviewed_user_id'))
                        ->orWhere(fn ($seller) => $seller->whereColumn('seller_id', 'reviews.reviewer_id')
                            ->whereColumn('buyer_id', 'reviews.reviewed_user_id'))))
                ->whereRaw("TRIM(COALESCE(comment, '')) <> ''")
                ->whereHas('reviewer', $publicMember)
                ->whereHas('reviewedUser', $publicMember)
                ->with([
                    'reviewer:id,name',
                    'serviceOrder:id,buyer_id,seller_id',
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
        ] + $this->problemPicker($request, $serviceCategories));
    }

    /**
     * Tuiles de besoins et index de la recherche du premier écran.
     * Mêmes situations que l'accueil connecté : elles ouvrent le parcours guidé /demande.
     */
    private function problemPicker(Request $request, array $serviceCategories): array
    {
        try {
            $territory = app(TerritoryResolver::class)->forUser(null, (array) ($request->attributes->get('user_geo') ?? []));
            $catalog = app(ServiceSituationCatalog::class);
            $situations = $catalog->searchIndex($territory);
            $byKey = array_column($situations, null, 'key');
            $tiles = collect(config('service_situations.public_tiles', []))
                ->concat(array_keys($byKey))->unique()
                ->map(fn ($key) => $byKey[$key] ?? null)->filter()->take(7)->all();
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
                'providersUrl' => route('providers.index'),
                'providersLabel' => 'Voir les prestataires',
                'fallbackUrl' => route('demand.create'),
                'fallbackLabel' => 'Je ne trouve pas : décrire mon besoin',
            ],
        ];
    }
}
