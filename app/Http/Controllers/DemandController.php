<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\DemandDraft;
use App\Models\User;
use App\Models\UserService;
use App\Services\AdLifecycleService;
use App\Services\Demand\GuidedDemandInput;
use App\Services\Demand\GuidedDemandPage;
use App\Services\GeocodingService;
use App\Services\SavedSearchService;
use App\Services\UsageAnalytics;
use App\Support\ServiceDemandIntakeSchema;
use App\Support\ServiceSituationCatalog;
use App\Support\TerritoryResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class DemandController extends Controller
{
    private const PUBLICATION_TERMS_VERSION = '2026-07-16';

    public function __construct(
        private SavedSearchService $savedSearchService,
        private GeocodingService $geocodingService,
        private AdLifecycleService $adLifecycle,
    ) {}

    /**
     * Affiche le formulaire simplifié de demande de service
     */
    public function create(Request $request)
    {
        // Parcours guidé : seulement pour une situation valide et disponible ici.
        // Sinon (clé absente, inconnue ou univers désactivé) : formulaire habituel.
        // Même limite de photos que partout ailleurs : 2, ou 4 avec Premium.
        $maxPhotos = $request->user()?->maxPhotosPerAd() ?? User::FREE_PHOTOS_PER_AD;

        $situationKey = $request->query('situation');
        if (is_string($situationKey) && $situationKey !== '') {
            $territory = app(TerritoryResolver::class)->forUser(
                $request->user(),
                (array) ($request->attributes->get('user_geo') ?? [])
            );
            $situation = app(ServiceSituationCatalog::class)->find($situationKey, $territory);

            if ($situation !== null) {
                return view('demands.guided', app(GuidedDemandPage::class)->build($request, $situation, $territory) + ['maxPhotos' => $maxPhotos]);
            }
        }

        $categoriesData = [];
        foreach (\App\Support\MarketplaceCategoryRegistry::enabledServices() as $name => $data) {
            $categoriesData[$name] = [
                'icon' => $data['icon'],
                'fa_icon' => $data['fa_icon'],
                'color' => $data['color'],
                'subcategories' => $data['subcategories'],
            ];
        }

        // Pré-sélection si paramètres dans l'URL
        $preCategory = $request->get('category');
        $preSubcategory = $request->get('subcategory');
        $intakeSchemas = ServiceDemandIntakeSchema::forForm(array_keys($categoriesData));
        $serverDraft = null;
        if ($request->user()) {
            $storedDraft = DemandDraft::where('user_id', $request->user()->id)->first();
            if ($storedDraft) {
                $serverDraft = array_merge($storedDraft->payload, [
                    'current_step' => $storedDraft->current_step,
                ]);
            }
        }

        // Pays présélectionné : celui du profil, sinon le territoire du visiteur
        // (un visiteur à Mayotte trouve « Mayotte » déjà choisi, et ses communes).
        $defaultCountry = $request->user()?->country;
        if (blank($defaultCountry)) {
            $territory = app(TerritoryResolver::class)->forUser(
                $request->user(),
                (array) ($request->attributes->get('user_geo') ?? [])
            );
            $defaultCountry = match (true) {
                $territory?->isOverseas() => $territory->label,
                $territory?->isDepartment() => 'France',
                default => null,
            };
        }
        if (! array_key_exists((string) $defaultCountry, config('locations.countries', []))) {
            $defaultCountry = null;
        }
        $defaultCity = $request->user()?->city;

        return view('demands.create', compact('categoriesData', 'preCategory', 'preSubcategory', 'intakeSchemas', 'serverDraft', 'defaultCountry', 'defaultCity', 'maxPhotos'));
    }

    /**
     * Synchronise uniquement les champs textuels d'un brouillon authentifié.
     * Les photos restent locales jusqu'à la publication.
     */
    public function saveDraft(Request $request)
    {
        $validated = $request->validate([
            'current_step' => ['required', 'integer', 'between:1,5'],
            'payload' => ['required', 'array'],
        ]);

        $allowed = [
            'version', 'main_category', 'category', 'country', 'city', 'location',
            'desired_date', 'time_window', 'title', 'description', 'price_type',
            'price', 'urgency', 'service_details',
        ];
        $payload = collect($validated['payload'])->only($allowed)->all();
        $payload['version'] = 2;
        $payload['current_step'] = $validated['current_step'];

        DemandDraft::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'payload' => $payload,
                'current_step' => $validated['current_step'],
                'last_activity_at' => now(),
            ]
        );

        return response()->json(['saved' => true]);
    }

    /** Abandonne le brouillon de demande du compte (carte « Reprendre ma demande » de l'accueil). */
    public function destroyDraft(Request $request)
    {
        DemandDraft::where('user_id', $request->user()->id)->delete();

        return redirect()->route('feed')->with('success', 'Votre brouillon de demande a été supprimé.');
    }

    /**
     * Enregistre la demande et redirige vers la page de matching
     */
    public function store(Request $request)
    {
        $services = \App\Support\MarketplaceCategoryRegistry::enabledServices();
        $mainCategories = array_keys($services);
        $subcategories = collect($services)
            ->flatMap(fn (array $category) => $category['subcategories'] ?? [])
            ->unique()
            ->values()
            ->all();

        // Parcours guidé : métier, précisions, titre et description préparés ici,
        // puis contrôlés par les mêmes règles que le formulaire habituel.
        $guided = null;
        if ($request->filled('situation_key')) {
            $guided = app(GuidedDemandInput::class)->prepare($request);
            $request->merge($guided['fields']);
        }

        $maxPhotos = $request->user()->maxPhotosPerAd();

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:2000',
            'main_category' => ['required', 'string', Rule::in($mainCategories)],
            'category' => ['required', 'string', Rule::in($subcategories)],
            'country' => 'required|string',
            'city' => 'nullable|string',
            'location' => 'nullable|string',
            'desired_date' => 'required|date|after_or_equal:today',
            'time_window' => 'required|in:flexible,morning,afternoon,evening',
            'price_type' => 'required|in:fixed,negotiable',
            'price' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('price_type') === 'fixed'),
                'numeric',
                'min:1',
            ],
            'urgency' => 'nullable|in:normal,urgent,tres_urgent',
            'photos' => 'nullable|array|max:'.$maxPhotos,
            'photos.*' => 'image|mimes:jpeg,png,webp|max:5120',
            'publication_confirmed' => ['required', 'accepted'],
            ...ServiceDemandIntakeSchema::validationRules($request->input('main_category')),
        ], [
            'publication_confirmed.required' => 'Acceptez les conditions de publication pour publier votre demande.',
            'publication_confirmed.accepted' => 'Acceptez les conditions de publication pour publier votre demande.',
            'photos.*.image' => 'Ce format de photo n’est pas accepté. Utilisez une photo JPEG, PNG ou WebP (les photos HEIC de l’iPhone ne sont pas lues).',
            'photos.*.mimes' => 'Ce format de photo n’est pas accepté. Utilisez une photo JPEG, PNG ou WebP (les photos HEIC de l’iPhone ne sont pas lues).',
            'photos.*.max' => 'Une photo dépasse 5 Mo. Choisissez une photo plus légère.',
            'photos.max' => $maxPhotos.' photos au plus.',
        ], ServiceDemandIntakeSchema::validationAttributes($request->input('main_category')));

        if (! in_array($request->category, $services[$request->main_category]['subcategories'] ?? [], true)) {
            return back()->withErrors([
                'category' => 'Le service selectionne ne correspond pas a la categorie choisie.',
            ])->withInput();
        }

        if ($guided !== null) {
            // Même suite de choix dans les 24 heures : on montre la demande déjà publiée.
            $existing = $this->adLifecycle->findRecentDuplicate(Auth::id(), $request->title, $request->category, 'demande');
            if ($existing !== null) {
                $this->recordUsage($request, 'demand_duplicate_redirect');

                return redirect()->route('demand.matching', $existing)->with('demand_duplicate', true);
            }
        } elseif ($this->adLifecycle->hasRecentDuplicate(
            Auth::id(),
            $request->title,
            $request->category,
            'demande'
        )) {
            return back()->withErrors([
                'title' => 'Une demande identique a déjà été publiée au cours des dernières 24 heures.',
            ])->withInput();
        }

        if (! $request->user()->canPublishNewAd()) {
            return back()->withErrors([
                'publication' => 'Vous avez atteint la limite de '.$request->user()->getMaxActiveAds().' annonces actives de votre compte. Mettez une annonce hors ligne depuis Mes annonces pour libérer une place. Votre brouillon est conservé.',
            ])->withInput();
        }

        $finalLocation = $request->location;
        if (empty($finalLocation) && $request->city && $request->city !== '__other__') {
            $finalLocation = $request->city;
        }

        if (empty($finalLocation)) {
            return back()->withErrors(['location' => 'Veuillez indiquer une ville.'])->withInput();
        }

        $selectedCity = $request->city && $request->city !== '__other__' ? $request->city : $finalLocation;

        // Géocodage
        $fullAddress = $finalLocation.', '.$request->country;
        $coordinates = $this->geocodingService->geocode($fullAddress);

        $ad = new Ad;
        $ad->title = $request->title;
        $ad->description = $request->description;
        $ad->category = $request->category;
        $ad->main_category = $request->main_category;
        $ad->publication_domain = 'service';
        $ad->ad_details = [
            'desired_date' => $request->desired_date,
            'time_window' => $request->time_window,
            'urgency' => $request->input('urgency', 'normal'),
            'service_details' => ServiceDemandIntakeSchema::sanitize(
                $request->main_category,
                $request->input('service_details', [])
            ),
        ];
        if ($guided !== null) {
            $ad->situation_key = $guided['situation']['key'];
            $ad->ad_details = [...$ad->ad_details, ...$guided['ad_details_extra']];
        }
        $ad->location = $finalLocation;
        $ad->city = $selectedCity;
        $ad->price_type = $request->price_type;
        $ad->price = $request->price_type === 'fixed' ? $request->price : null;
        $ad->service_type = 'demande';
        $ad->expires_at = $this->adLifecycle->expiresAtFor('demande');
        $ad->publication_terms_accepted_at = now();
        $ad->publication_terms_version = self::PUBLICATION_TERMS_VERSION;
        $ad->radius_km = 50;
        $ad->user_id = Auth::id();
        $ad->country = $request->country;
        $ad->reply_restriction = 'everyone';
        $ad->visibility = 'public';
        $ad->is_urgent = ($request->urgency === 'urgent' || $request->urgency === 'tres_urgent');

        if ($coordinates) {
            $ad->latitude = $coordinates['latitude'];
            $ad->longitude = $coordinates['longitude'];
            $ad->address = $coordinates['address'];
            $ad->postal_code = $coordinates['postal_code'];
        }

        $ad->save();

        // Photos
        if ($request->hasFile('photos')) {
            $paths = [];
            foreach ($request->file('photos') as $photo) {
                $paths[] = $photo->store('ads', config('filesystems.default', 'public'));
            }
            $ad->photos = $paths;
            $ad->save();
        }

        // Notifier les professionnels correspondants
        try {
            app(AdController::class)->notifyMatchingProfessionals($ad);
        } catch (\Exception $e) {
            Log::error('Demand matching notification failed: '.$e->getMessage(), [
                'ad_id' => $ad->id,
                'category' => $ad->category,
                'exception' => get_class($e),
            ]);
        }

        try {
            $this->savedSearchService->processNewAd($ad);
        } catch (\Throwable $exception) {
            Log::warning('Saved search matching failed for demand #'.$ad->id.': '.$exception->getMessage());
        }

        DemandDraft::where('user_id', Auth::id())->delete();

        $this->recordUsage($request, $guided !== null ? 'demand_published_guided' : 'demand_published_free');
        app(\App\Services\CampaignTracker::class)->record(\App\Services\CampaignTracker::DEMAND_PUBLISHED, $request);

        return redirect()->route('demand.matching', $ad)->with('demand_published', true);
    }

    /** Compteur agrégé, sans donnée personnelle ; une panne de mesure ne bloque jamais la publication. */
    private function recordUsage(Request $request, string $event): void
    {
        if (UsageAnalytics::isInternal($request) || \App\Support\AutomatedTraffic::forRequest($request)) {
            return;
        }

        try {
            app(UsageAnalytics::class)->record(
                $event,
                'demand.store',
                (string) $request->attributes->get('device_type', 'desktop')
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Page de résultats : professionnels correspondant à la demande
     */
    public function matching(Ad $ad)
    {
        abort_unless(Auth::id() === $ad->user_id || Auth::user()?->hasAdminPrivilege('manage_ads'), 403);

        if ($ad->service_type !== 'demande') {
            return redirect()->route('feed');
        }

        $ad->loadCount('serviceProposals');

        $category = $ad->category;
        $professionals = collect();

        // Chercher les pros via la table user_services
        $serviceUserIds = UserService::where('is_active', true)
            ->where(function ($q) use ($category) {
                $q->where('main_category', $category)
                    ->orWhere('subcategory', $category);
            })
            ->where('user_id', '!=', $ad->user_id)
            ->pluck('user_id')
            ->unique();

        // Chercher les pros via leurs catégories de profil : seulement les comptes
        // sans compétence enregistrée (App\Services\ProviderSkills).
        $profileProIds = User::where('id', '!=', $ad->user_id)
            ->where(function ($q) {
                $q->where('user_type', 'professionnel')
                    ->orWhere('is_service_provider', true);
            })
            ->whereDoesntHave('services')
            ->get()
            ->filter(function ($user) use ($category) {
                $proCats = $user->pro_service_categories ?? [];
                $subCats = $user->service_subcategories ?? [];

                return in_array($category, $proCats)
                    || in_array($category, is_array($subCats) ? $subCats : [])
                    || $user->profession === $category;
            })
            ->pluck('id');

        // Chercher les pros via leurs annonces dans la même catégorie
        $adProIds = User::where('id', '!=', $ad->user_id)
            ->where(function ($q) {
                $q->where('user_type', 'professionnel')
                    ->orWhere('is_service_provider', true);
            })
            ->whereHas('ads', function ($q) use ($category) {
                $q->where('status', 'active')
                    ->where('service_type', 'offre')
                    ->where('category', $category);
            })
            ->pluck('id');

        $allProIds = $serviceUserIds->merge($profileProIds)->merge($adProIds)->unique();

        if ($allProIds->isNotEmpty()) {
            $professionals = User::withoutInvisibleAdmins()->whereIn('id', $allProIds)
                ->with(['services'])
                ->withCount(['ads as active_ads_count' => function ($q) {
                    $q->where('status', 'active');
                }])
                ->get()
                ->sortByDesc(function ($user) {
                    // Trier : abonnés Pro > prestataires > ancienneté
                    $score = 0;
                    if ($user->hasActiveProSubscription()) {
                        $score += 100;
                    }
                    if ($user->is_service_provider) {
                        $score += 50;
                    }

                    return $score;
                });
        }

        // Chercher aussi dans la catégorie parente (plus large) si peu de résultats
        $parentCategory = null;
        $additionalPros = collect();
        if ($professionals->count() < 5) {
            foreach (\App\Support\MarketplaceCategoryRegistry::enabledServices() as $catName => $catData) {
                if (in_array($category, $catData['subcategories'] ?? [])) {
                    $parentCategory = $catName;
                    break;
                }
            }

            if ($parentCategory) {
                $siblingSubcats = config("categories.services.{$parentCategory}.subcategories", []);
                $extraIds = UserService::where('is_active', true)
                    ->whereIn('subcategory', $siblingSubcats)
                    ->where('user_id', '!=', $ad->user_id)
                    ->whereNotIn('user_id', $allProIds)
                    ->pluck('user_id')
                    ->unique()
                    ->take(10);

                if ($extraIds->isNotEmpty()) {
                    $additionalPros = User::withoutInvisibleAdmins()->whereIn('id', $extraIds)
                        ->with(['services'])
                        ->get();
                }
            }
        }

        return view('demands.matching', compact('ad', 'professionals', 'additionalPros', 'parentCategory'));
    }

    /**
     * API : retourne les pros matching en JSON (pour AJAX)
     */
    public function matchingApi(Ad $ad)
    {
        abort_unless(Auth::id() === $ad->user_id || Auth::user()?->hasAdminPrivilege('manage_ads'), 403);

        if ($ad->service_type !== 'demande') {
            return response()->json(['success' => false], 400);
        }

        $category = $ad->category;

        $serviceUserIds = UserService::where('is_active', true)
            ->where(function ($q) use ($category) {
                $q->where('main_category', $category)
                    ->orWhere('subcategory', $category);
            })
            ->where('user_id', '!=', $ad->user_id)
            ->pluck('user_id')
            ->unique();

        $profileProIds = User::where('id', '!=', $ad->user_id)
            ->where(function ($q) {
                $q->where('user_type', 'professionnel')
                    ->orWhere('is_service_provider', true);
            })
            ->whereDoesntHave('services')
            ->get()
            ->filter(function ($user) use ($category) {
                $proCats = $user->pro_service_categories ?? [];
                $subCats = $user->service_subcategories ?? [];

                return in_array($category, $proCats)
                    || in_array($category, is_array($subCats) ? $subCats : []);
            })
            ->pluck('id');

        $allProIds = $serviceUserIds->merge($profileProIds)->unique();

        $professionals = User::withoutInvisibleAdmins()->whereIn('id', $allProIds)
            ->with(['services'])
            ->get()
            ->map(function ($pro) {
                return [
                    'id' => $pro->id,
                    'name' => $pro->name,
                    'avatar' => $pro->avatar ? storage_url($pro->avatar) : null,
                    'profession' => $pro->profession,
                    'city' => $pro->city,
                    'bio' => \Str::limit($pro->bio, 120),
                    'is_pro' => $pro->hasActiveProSubscription(),
                    'is_verified' => $pro->is_verified ?? false,
                    'profile_url' => route('profile.public', $pro->id),
                ];
            });

        return response()->json([
            'success' => true,
            'professionals' => $professionals,
            'total' => $professionals->count(),
        ]);
    }
}
