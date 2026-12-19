<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\PhotoProject;
use App\Models\ServiceOrder;
use App\Models\ServiceProposal;
use App\Models\User;
use App\Models\UserService;
use App\Notifications\NewAdMatchingNotification;
use App\Services\AdLifecycleService;
use App\Services\AdPublicationSchema;
use App\Services\GeocodingService;
use App\Services\PhotoPublication;
use App\Services\SavedSearchService;
use App\Support\MarketplaceCategoryRegistry;
use App\Support\ServiceDemandIntakeSchema;
use App\Support\TerritoryResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AdController extends Controller
{
    private const PUBLICATION_TERMS_VERSION = '2026-07-16';

    public function __construct(
        private SavedSearchService $savedSearchService,
        private AdPublicationSchema $publicationSchema,
        private AdLifecycleService $adLifecycle
    ) {}

    /**
     * Display a listing of the resource with advanced search.
     */
    public function index(Request $request)
    {
        $isMyAds = false;
        $userFilter = $request->input('user');

        if ($userFilter && Auth::check() && (int) $userFilter === Auth::id()) {
            $query = Ad::query()->where('user_id', Auth::id());
            $isMyAds = true;
        } else {
            // Les annonces des comptes internes ou de test ne sont pas publiques.
            $query = Ad::marketplaceActive()->excludingHiddenAuthors();
        }

        // Filtres de recherche
        $searchTerm = $request->input('q');
        $location = $request->input('location');
        $category = $request->input('category');
        $radius = $request->input('radius', 10); // Rayon par défaut 10km
        $minPrice = $request->input('min_price');
        $maxPrice = $request->input('max_price');
        $serviceType = $request->input('service_type');
        if (! $serviceType) {
            $serviceType = match ($request->input('type')) {
                'offres' => 'offre',
                'demandes' => 'demande',
                default => null,
            };
        }
        $sort = $request->input('sort', 'newest');

        // Recherche par mot-clé
        if ($searchTerm) {
            $query->search($searchTerm);
        }

        // Recherche par catégorie
        if ($category) {
            $configuredCategories = MarketplaceCategoryRegistry::enabledAll();

            if (isset($configuredCategories[$category])) {
                $query->whereIn('category', array_merge(
                    [$category],
                    $configuredCategories[$category]['subcategories'] ?? []
                ));
            } else {
                $query->byCategory($category);
            }
        }

        // Recherche par type de service
        if ($serviceType) {
            $query->where('service_type', $serviceType);
        }

        // Recherche par prix
        if ($minPrice !== null || $maxPrice !== null) {
            $query->byPriceRange($minPrice, $maxPrice);
        }

        // Recherche géolocalisée
        $hasGeoSearch = false;
        if ($location) {
            $geocodingService = new GeocodingService;
            $coordinates = $geocodingService->geocode($location);

            if ($coordinates) {
                $query->withinRadius(
                    $coordinates['latitude'],
                    $coordinates['longitude'],
                    $radius
                );
                $hasGeoSearch = true;
            } else {
                // Fallback : recherche textuelle
                $query->where('location', 'LIKE', "%{$location}%");
            }
        } elseif ($request->has('lat') && $request->has('lng')) {
            // Si coordonnées directes fournies
            $query->withinRadius(
                $request->input('lat'),
                $request->input('lng'),
                $radius
            );
            $hasGeoSearch = true;
        }

        // Demandes dont l'option Urgent est en cours (nouvelles règles de mise en avant).
        $newPromotionRules = \App\Support\AdPromotionCatalog::newRulesActive();
        $urgentOnly = $newPromotionRules && $request->boolean('urgent');
        if ($urgentOnly) {
            $query->promotedUrgent();
        }

        // Nouvelles règles : chaque annonce sait si elle est sponsorisée (boost acheté
        // ou abonnement de l'auteur), quel que soit le tri, pour porter la bonne mention.
        if ($newPromotionRules && ! $isMyAds) {
            app(\App\Services\ClientFeedOffersService::class)->addPromotedColumn($query);
        }

        // Tri
        $sponsoredFirst = false;
        if (! $hasGeoSearch) {
            switch ($sort) {
                case 'price_low':
                    $query->orderBy('price', 'asc');
                    break;
                case 'price_high':
                    $query->orderBy('price', 'desc');
                    break;
                case 'newest':
                default:
                    // Nouvelles règles : dans le tri par défaut, les offres sponsorisées
                    // passent d'abord, puis les plus récentes (dernière remontée ou
                    // publication). Un tri choisi par le visiteur n'est jamais modifié.
                    if ($newPromotionRules && ! $isMyAds) {
                        $query->orderByDesc('feed_is_promoted');
                        $sponsoredFirst = true;
                    }
                    $query->orderByRaw(Ad::freshnessSql().' DESC')->orderByDesc('ads.id');
                    break;
            }
        }

        // Pagination
        $ads = $query->paginate(12)->appends($request->query());

        // Services populaires pour suggestions
        $popularServices = Ad::popularServicesByRegion($location ?? 'France');

        // Catégories disponibles - depuis config/categories.php (source unique)
        $categories = array_keys(MarketplaceCategoryRegistry::enabledAll());

        return view('ads.index', compact('ads', 'popularServices', 'categories', 'isMyAds',
            'newPromotionRules', 'sponsoredFirst', 'urgentOnly'));
    }

    /**
     * Display the authenticated user's ads.
     */
    public function myAds(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        return response()->view('ads.mine', app(\App\Services\MemberPublicationsService::class)->data($request->user(), $request))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // Vérifier si l'utilisateur est connecté
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', 'Vous devez être connecté pour publier une annonce.');
        }

        // Catégories disponibles - depuis config/categories.php (source unique)
        $categories = array_keys(MarketplaceCategoryRegistry::enabledAll());

        $publicationSchemas = $this->publicationSchema->schemasForForm();

        $creation = null;
        if ($request->filled('creation') && ! $request->old('creation_removed')) {
            $creation = PhotoProject::owned($request->user(), $request->integer('creation'));
            if ($creation->revision !== $request->integer('revision')) {
                return redirect()->route('pro.creations.index')->with('warning', 'Le visuel a changé. Vérifiez la nouvelle version avant publication.');
            }
        }

        return view('ads.create', compact('categories', 'publicationSchemas', 'creation'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            if (! Auth::user()?->canPublishNewAd()) {
                return back()
                    ->withErrors(['general' => 'Vous avez atteint la limite d’annonces actives de votre compte. Archivez une annonce avant d’en publier une nouvelle.'])
                    ->withInput();
            }

            $maxPhotos = Auth::user()->maxPhotosPerAd() - (int) $request->filled('photo_project');
            $publicationContext = $this->publicationSchema->resolve(
                $request->input('main_category'),
                $request->input('category')
            );
            $this->ensureCategoryIsEnabled($publicationContext, $request->input('category'));
            $request->merge([
                'price_type' => $this->resolvePriceType($request, null, $publicationContext['domain']),
                'main_category' => $publicationContext['main_category'],
                'publication_domain' => $publicationContext['domain'],
            ]);

            // Valider les données
            $request->validate(array_merge([
                'title' => 'required|string|min:8|max:255',
                'photo_project' => 'nullable|integer|min:1',
                'photo_revision' => 'required_with:photo_project|nullable|integer|min:1',
                'description' => 'required|string|min:30|max:5000',
                'main_category' => 'nullable|string|max:100',
                'category' => 'required|string|max:100',
                'country' => 'required|string',
                'city' => 'nullable|string',
                'location' => 'nullable|string',
                'price_type' => 'required|in:fixed,hourly,negotiable',
                'price' => 'nullable|required_unless:price_type,negotiable|numeric|min:0',
                'service_type' => 'required|in:offre,demande',
                'radius_km' => 'nullable|integer|min:1|max:100',
                'photos' => 'nullable|array|max:'.$maxPhotos,
                'photos.*' => 'image|mimes:jpeg,png,webp|max:5120',
                'reply_restriction' => 'nullable|in:everyone,pro_only,verified_only',
                'visibility' => 'nullable|in:public,pro_targeted',
                'target_categories' => 'nullable|array',
                'target_categories.*' => 'string',
                'accept_conditions' => 'accepted',
            ], $this->publicationSchema->validationRules($publicationContext['domain'])), [],
                $this->publicationSchema->validationAttributes($publicationContext['domain'])
            );

            [$priceType, $price] = $this->normalizedPriceData($request);

            if ($request->service_type === 'offre' && ! $this->canPublishProfessionalOffer(Auth::user())) {
                return back()
                    ->withErrors(['service_type' => 'Les offres professionnelles sont réservées aux comptes professionnels ou prestataires.'])
                    ->withInput();
            }

            if ($this->adLifecycle->hasRecentDuplicate(
                Auth::id(),
                $request->title,
                $request->category,
                $request->service_type
            )) {
                return back()
                    ->withErrors(['title' => 'Une annonce identique a déjà été publiée au cours des dernières 24 heures.'])
                    ->withInput();
            }

            // Déterminer la localisation finale
            $finalLocation = $request->location;
            if (empty($finalLocation) && $request->city && $request->city !== '__other__') {
                $finalLocation = $request->city;
            }

            if (empty($finalLocation)) {
                return back()->withErrors(['location' => 'Veuillez sélectionner une ville ou saisir une adresse.'])->withInput();
            }

            $selectedCity = $request->city && $request->city !== '__other__' ? $request->city : $finalLocation;

            // Construire l'adresse complète pour le géocodage
            $fullAddress = $finalLocation.', '.$request->country;

            // Géocoder l'adresse
            $coordinates = null;
            try {
                $geocodingService = new GeocodingService;
                $coordinates = $geocodingService->geocode($fullAddress);
            } catch (\Exception $e) {
                Log::warning('Géocodage échoué lors de la création: '.$e->getMessage());
            }

            // Créer l'annonce
            $ad = new Ad;
            $ad->title = $request->title;
            $ad->description = $request->description;
            $ad->category = $request->category;
            $ad->main_category = $publicationContext['main_category'];
            $ad->publication_domain = $publicationContext['domain'];
            $ad->ad_details = $this->publicationSchema->sanitizeDetails(
                $publicationContext['domain'],
                $request->input('ad_details', [])
            );
            $ad->location = $finalLocation;
            $ad->city = $selectedCity;
            $ad->price_type = $priceType;
            $ad->price = $price;
            $ad->service_type = $request->service_type;
            $ad->expires_at = $this->adLifecycle->expiresAtFor($request->service_type);
            $ad->publication_terms_accepted_at = now();
            $ad->publication_terms_version = self::PUBLICATION_TERMS_VERSION;
            $ad->radius_km = $request->radius_km ?? 10;
            $ad->user_id = Auth::id();
            $ad->country = $request->country;
            $ad->reply_restriction = $request->reply_restriction ?? 'everyone';
            $ad->visibility = $request->visibility ?? 'public';
            $ad->target_categories = $request->visibility === 'pro_targeted' ? $request->target_categories : null;

            // Si géocodage réussi
            if ($coordinates) {
                $ad->latitude = $coordinates['latitude'];
                $ad->longitude = $coordinates['longitude'];
                $ad->address = $coordinates['address'];
                $ad->postal_code = $coordinates['postal_code'];
            }

            if ($request->filled('photo_project')) {
                try {
                    app(PhotoPublication::class)->publish($request->user(), $request->integer('photo_project'), $request->integer('photo_revision'), $ad);
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    return back()->withErrors(['photos' => 'Cette création est indisponible ou a changé. Vérifiez-la dans Mes créations.'])->withInput();
                } catch (\Throwable $e) {
                    report($e);

                    return back()->withErrors(['photos' => 'Le visuel n’a pas pu être publié. Votre annonce n’a pas été créée.'])->withInput();
                }
            } else {
                $ad->save();
            }

            if ($request->hasFile('photos')) {
                try {
                    $defaultDisk = config('filesystems.default', 'public');
                    $diskDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');

                    Log::info('Ad photos upload — disk: '.$defaultDisk.', driver: '.$diskDriver, [
                        'ad_id' => $ad->id,
                        'photo_count' => count($request->file('photos')),
                    ]);

                    $paths = $ad->photos ?? [];
                    foreach ($request->file('photos') as $photo) {
                        $path = $photo->store('ads', $defaultDisk);
                        if ($path) {
                            $paths[] = $path;
                        } else {
                            Log::error('Ad photo store() returned empty path', [
                                'ad_id' => $ad->id,
                                'disk' => $defaultDisk,
                                'driver' => $diskDriver,
                            ]);
                        }
                    }
                    $ad->photos = $paths;
                    $ad->save();

                    Log::info('Ad photos stored successfully', ['ad_id' => $ad->id, 'paths' => $paths]);
                } catch (\Exception $e) {
                    Log::error('Erreur upload photos pour annonce #'.$ad->id.': '.$e->getMessage(), [
                        'exception' => get_class($e),
                        'trace' => $e->getTraceAsString(),
                    ]);
                    // Ad was already saved — continue to redirect rather than failing the whole request.
                }
            }

            // Notifier les professionnels correspondants
            try {
                $this->notifyMatchingProfessionals($ad);
            } catch (\Exception $e) {
                Log::warning('Failed to notify matching professionals for ad #'.$ad->id.': '.$e->getMessage());
            }

            try {
                $this->savedSearchService->processNewAd($ad);
            } catch (\Throwable $exception) {
                Log::warning('Failed to notify saved searches for ad #'.$ad->id.': '.$exception->getMessage());
            }

            // Rediriger vers la page après publication (urgent + boost)
            return redirect()->route('boost.after-creation', $ad);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('STORE AD CRASH: '.$e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile().':'.$e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->withErrors(['general' => 'Erreur serveur: '.$e->getMessage()])->withInput();
        }
    }

    /**
     * Store a new ad via AJAX from the feed popup (returns JSON).
     */
    public function storeFromPopup(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Non authentifié.'], 401);
        }

        if (! Auth::user()->canPublishNewAd()) {
            return response()->json([
                'success' => false,
                'message' => 'Vous avez atteint la limite d’annonces actives de votre compte.',
            ], 422);
        }

        $maxPhotos = Auth::user()->maxPhotosPerAd();
        $publicationContext = $this->publicationSchema->resolve(
            $request->input('main_category'),
            $request->input('category')
        );
        $this->ensureCategoryIsEnabled($publicationContext, $request->input('category'));
        $request->merge([
            'price_type' => $this->resolvePriceType($request, null, $publicationContext['domain']),
            'main_category' => $publicationContext['main_category'],
            'publication_domain' => $publicationContext['domain'],
        ]);

        $request->validate(array_merge([
            'title' => 'required|string|min:8|max:255',
            'description' => 'required|string|min:30|max:5000',
            'main_category' => 'nullable|string|max:100',
            'category' => 'required|string|max:100',
            'country' => 'required|string',
            'city' => 'nullable|string',
            'location' => 'nullable|string',
            'price_type' => 'required|in:fixed,hourly,negotiable',
            'price' => 'nullable|required_unless:price_type,negotiable|numeric|min:0',
            'service_type' => 'required|in:offre,demande',
            'photos' => 'nullable|array|max:'.$maxPhotos,
            'photos.*' => 'image|mimes:jpeg,png,webp|max:5120',
            'accept_conditions' => 'accepted',
        ], $this->publicationSchema->validationRules($publicationContext['domain'])), [],
            $this->publicationSchema->validationAttributes($publicationContext['domain'])
        );

        [$priceType, $price] = $this->normalizedPriceData($request);

        if ($request->service_type === 'offre' && ! $this->canPublishProfessionalOffer(Auth::user())) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'service_type' => ['Les offres professionnelles sont réservées aux comptes professionnels ou prestataires.'],
                ],
            ], 422);
        }

        if ($this->adLifecycle->hasRecentDuplicate(
            Auth::id(),
            $request->title,
            $request->category,
            $request->service_type
        )) {
            return response()->json([
                'success' => false,
                'errors' => ['title' => ['Une annonce identique a déjà été publiée au cours des dernières 24 heures.']],
            ], 422);
        }

        $finalLocation = $request->location;
        if (empty($finalLocation) && $request->city && $request->city !== '__other__') {
            $finalLocation = $request->city;
        }

        if (empty($finalLocation)) {
            return response()->json(['success' => false, 'errors' => ['location' => ['Veuillez sélectionner une ville.']]], 422);
        }

        $selectedCity = $request->city && $request->city !== '__other__' ? $request->city : $finalLocation;

        $fullAddress = $finalLocation.', '.$request->country;
        $coordinates = null;
        try {
            $geocodingService = new GeocodingService;
            $coordinates = $geocodingService->geocode($fullAddress);
        } catch (\Exception $e) {
            Log::warning('Géocodage échoué (popup): '.$e->getMessage());
        }

        $ad = new Ad;
        $ad->title = $request->title;
        $ad->description = $request->description;
        $ad->category = $request->category;
        $ad->main_category = $publicationContext['main_category'];
        $ad->publication_domain = $publicationContext['domain'];
        $ad->ad_details = $this->publicationSchema->sanitizeDetails(
            $publicationContext['domain'],
            $request->input('ad_details', [])
        );
        $ad->location = $finalLocation;
        $ad->city = $selectedCity;
        $ad->price_type = $priceType;
        $ad->price = $price;
        $ad->service_type = $request->service_type;
        $ad->expires_at = $this->adLifecycle->expiresAtFor($request->service_type);
        $ad->publication_terms_accepted_at = now();
        $ad->publication_terms_version = self::PUBLICATION_TERMS_VERSION;
        $ad->radius_km = 10;
        $ad->user_id = Auth::id();
        $ad->country = $request->country;
        $ad->reply_restriction = 'everyone';
        $ad->visibility = 'public';

        if ($coordinates) {
            $ad->latitude = $coordinates['latitude'];
            $ad->longitude = $coordinates['longitude'];
            $ad->address = $coordinates['address'];
            $ad->postal_code = $coordinates['postal_code'];
        }

        $ad->save();

        if ($request->hasFile('photos')) {
            try {
                $defaultDisk = config('filesystems.default', 'public');
                $diskDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');

                Log::info('Popup ad photos upload — disk: '.$defaultDisk.', driver: '.$diskDriver, [
                    'ad_id' => $ad->id,
                    'photo_count' => count($request->file('photos')),
                ]);

                $paths = [];
                foreach ($request->file('photos') as $photo) {
                    $path = $photo->store('ads', $defaultDisk);
                    if ($path) {
                        $paths[] = $path;
                    } else {
                        Log::error('Popup ad photo store() returned empty path', [
                            'ad_id' => $ad->id,
                            'disk' => $defaultDisk,
                            'driver' => $diskDriver,
                        ]);
                    }
                }
                $ad->photos = $paths;
                $ad->save();

                Log::info('Popup ad photos stored successfully', ['ad_id' => $ad->id, 'paths' => $paths]);
            } catch (\Exception $e) {
                Log::error('Erreur upload photos pour annonce #'.$ad->id.': '.$e->getMessage(), [
                    'exception' => get_class($e),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }

        try {
            $this->notifyMatchingProfessionals($ad);
        } catch (\Exception $e) {
            Log::warning('Failed to notify matching professionals for ad #'.$ad->id.': '.$e->getMessage());
        }

        try {
            $this->savedSearchService->processNewAd($ad);
        } catch (\Throwable $exception) {
            Log::warning('Failed to notify saved searches for popup ad #'.$ad->id.': '.$exception->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Votre demande a été publiée avec succès !',
            'ad_id' => $ad->id,
            'redirect_url' => route('boost.after-creation', $ad),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Ad $ad)
    {
        $canInspectDisabledAd = Auth::check()
            && (Auth::id() === $ad->user_id || Auth::user()?->hasAdminPrivilege('manage_ads'));
        abort_if(! $canInspectDisabledAd && $ad->user?->isInvisibleAdmin(), 404);
        $isPublicationActive = $ad->status === 'active'
            && (! $ad->expires_at || $ad->expires_at->isFuture());

        $isVisiblePublication = $isPublicationActive
            && MarketplaceCategoryRegistry::isVisible($ad->main_category, $ad->category);

        if (! $isVisiblePublication && ! $canInspectDisabledAd) {
            // Les notifications et les messages conservent des liens vers des annonces
            // qui ont pu expirer entre-temps. Pour un membre connecte, un 404 brut est
            // incomprehensible : on le ramene au fil avec une explication.
            if (Auth::check()) {
                return redirect()
                    ->route('feed')
                    ->with('info', $ad->expires_at && $ad->expires_at->isPast()
                        ? 'Cette annonce a expiré et n’est plus consultable.'
                        : 'Cette annonce n’est plus disponible.');
            }

            abort(404);
        }

        $isSaved = Auth::check() ? Auth::user()->hasSavedAd($ad) : false;

        // Vue comptée une fois par visiteur et par jour, jamais pour l'auteur ni
        // pour une annonce qui n'est plus publique.
        if ($isVisiblePublication) {
            app(\App\Services\AdViewCounter::class)->record($ad, Auth::user(), request());
        }

        if (Auth::id() === $ad->user_id && $ad->service_type === 'demande') {
            $ad->loadCount([
                'serviceProposals as comparable_proposals_count' => fn ($query) => $query
                    ->whereIn('status', [ServiceProposal::STATUS_PENDING, ServiceProposal::STATUS_ACCEPTED]),
            ]);
        }

        $publicationContext = $this->publicationSchema->resolve($ad->main_category, $ad->category);
        $publicationDomain = $ad->publication_domain ?: $publicationContext['domain'];
        $publicationDetails = $this->publicationSchema->presentationDetails($publicationDomain, $ad->ad_details);
        if (in_array($publicationDomain, ['service', 'services'], true) && $ad->service_type === 'demande') {
            $publicationDomain = 'service';
            $publicationDetails = ServiceDemandIntakeSchema::presentationDetails($ad->main_category, $ad->ad_details);
        }

        return view('ads.show', compact('ad', 'isSaved', 'publicationDomain', 'publicationDetails'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ad $ad)
    {
        // Vérifier que l'utilisateur est propriétaire
        if (Auth::id() !== $ad->user_id) {
            abort(403);
        }

        // Catégories disponibles - depuis config/categories.php (source unique)
        $categories = array_keys(MarketplaceCategoryRegistry::enabledAll());
        $publicationSchemas = $this->publicationSchema->schemasForForm();

        return view('ads.edit', compact('ad', 'categories', 'publicationSchemas'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Ad $ad)
    {
        try {
            // Vérifier que l'utilisateur est propriétaire
            if (Auth::id() !== $ad->user_id) {
                abort(403);
            }

            $maxPhotos = Auth::user()?->maxPhotosPerAd() ?? \App\Models\User::FREE_PHOTOS_PER_AD;
            $publicationContext = $this->publicationSchema->resolve(
                $request->input('main_category'),
                $request->input('category')
            );
            $this->ensureCategoryIsEnabled($publicationContext, $request->input('category'));
            $request->merge([
                'price_type' => $this->resolvePriceType($request, $ad, $publicationContext['domain']),
                'main_category' => $publicationContext['main_category'],
                'publication_domain' => $publicationContext['domain'],
            ]);

            $request->validate(array_merge([
                'title' => 'required|string|max:255',
                'description' => 'required|string',
                'main_category' => 'nullable|string|max:100',
                'category' => 'required|string|max:100',
                'country' => 'required|string',
                'city' => 'nullable|string',
                'location' => 'nullable|string',
                'price_type' => 'required|in:fixed,hourly,negotiable',
                'price' => 'nullable|required_unless:price_type,negotiable|numeric|min:0',
                'service_type' => 'required|in:offre,demande',
                'radius_km' => 'nullable|integer|min:1|max:100',
                'photos' => 'nullable|array|max:'.$maxPhotos,
                'photos.*' => 'image|mimes:jpeg,png,webp|max:5120',
                'reply_restriction' => 'nullable|in:everyone,pro_only,verified_only',
                'visibility' => 'nullable|in:public,pro_targeted',
                'target_categories' => 'nullable|array',
                'target_categories.*' => 'string',
            ], $this->publicationSchema->validationRules($publicationContext['domain'])), [],
                $this->publicationSchema->validationAttributes($publicationContext['domain'])
            );

            [$priceType, $price] = $this->normalizedPriceData($request);

            if ($request->service_type === 'offre' && ! $this->canPublishProfessionalOffer(Auth::user())) {
                return back()
                    ->withErrors(['service_type' => 'Les offres professionnelles sont réservées aux comptes professionnels ou prestataires.'])
                    ->withInput();
            }

            // Déterminer la localisation finale
            $finalLocation = $request->location;
            if (empty($finalLocation) && $request->city && $request->city !== '__other__') {
                $finalLocation = $request->city;
            }

            if (empty($finalLocation)) {
                return back()->withErrors(['location' => 'Veuillez sélectionner une ville ou saisir une adresse.'])->withInput();
            }

            $selectedCity = $request->city && $request->city !== '__other__' ? $request->city : $finalLocation;

            // Re-géocoder si la localisation ou le pays a changé
            if ($ad->location !== $finalLocation || $ad->country !== $request->country) {
                try {
                    $fullAddress = $finalLocation.', '.$request->country;
                    $geocodingService = new GeocodingService;
                    $coordinates = $geocodingService->geocode($fullAddress);

                    if ($coordinates) {
                        $ad->latitude = $coordinates['latitude'];
                        $ad->longitude = $coordinates['longitude'];
                        $ad->address = $coordinates['address'];
                        $ad->postal_code = $coordinates['postal_code'];
                    }
                } catch (\Exception $e) {
                    Log::warning('Géocodage échoué pour annonce #'.$ad->id.': '.$e->getMessage());
                }
            }

            $ad->title = $request->title;
            $ad->description = $request->description;
            $ad->category = $request->category;
            $previousMainCategory = $ad->main_category;
            $previousDetails = is_array($ad->ad_details) ? $ad->ad_details : [];
            $ad->main_category = $publicationContext['main_category'];
            $ad->publication_domain = $publicationContext['domain'];
            $updatedDetails = $this->publicationSchema->sanitizeDetails(
                $publicationContext['domain'],
                $request->input('ad_details', [])
            );
            if ($publicationContext['domain'] === 'service' && $request->service_type === 'demande') {
                foreach (['desired_date', 'time_window', 'urgency'] as $commonDetail) {
                    if (array_key_exists($commonDetail, $previousDetails)) {
                        $updatedDetails[$commonDetail] = $previousDetails[$commonDetail];
                    }
                }

                if ($previousMainCategory === $publicationContext['main_category']
                    && is_array($previousDetails['service_details'] ?? null)) {
                    $updatedDetails['service_details'] = ServiceDemandIntakeSchema::sanitize(
                        $publicationContext['main_category'],
                        $previousDetails['service_details']
                    );
                }
            }
            $ad->ad_details = $updatedDetails;
            $ad->location = $finalLocation;
            $ad->city = $selectedCity;
            $ad->country = $request->country;
            $ad->price_type = $priceType;
            $ad->price = $price;
            $ad->service_type = $request->service_type;
            $ad->radius_km = $request->input('radius_km', 10);
            $ad->reply_restriction = $request->input('reply_restriction', 'everyone');
            $ad->visibility = $request->input('visibility', 'public');
            $ad->target_categories = $request->input('visibility') === 'pro_targeted' ? $request->input('target_categories') : null;
            $ad->save();

            if ($request->hasFile('photos')) {
                try {
                    $defaultDisk = config('filesystems.default', 'public');
                    $diskDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');

                    Log::info('Ad update photos upload — disk: '.$defaultDisk.', driver: '.$diskDriver, [
                        'ad_id' => $ad->id,
                        'photo_count' => count($request->file('photos')),
                    ]);

                    $existing = $ad->photos ?? [];
                    foreach ($existing as $path) {
                        try {
                            Storage::disk($defaultDisk)->delete($path);
                        } catch (\Exception $e) {
                            Log::warning('Could not delete old ad photo: '.$e->getMessage(), [
                                'ad_id' => $ad->id,
                                'path' => $path,
                            ]);
                        }
                    }
                    $paths = [];
                    foreach ($request->file('photos') as $photo) {
                        $path = $photo->store('ads', $defaultDisk);
                        if ($path) {
                            $paths[] = $path;
                        } else {
                            Log::error('Ad update photo store() returned empty path', [
                                'ad_id' => $ad->id,
                                'disk' => $defaultDisk,
                                'driver' => $diskDriver,
                            ]);
                        }
                    }
                    $ad->photos = $paths;
                    $ad->save();

                    Log::info('Ad update photos stored successfully', ['ad_id' => $ad->id, 'paths' => $paths]);
                } catch (\Exception $e) {
                    Log::error('Erreur upload photos pour annonce #'.$ad->id.': '.$e->getMessage(), [
                        'exception' => get_class($e),
                        'trace' => $e->getTraceAsString(),
                    ]);

                    return back()->withErrors(['photos' => 'Erreur lors du téléchargement des photos. Veuillez réessayer.'])->withInput();
                }
            }

            return redirect()->route('ads.show', $ad)->with('success', 'Annonce mise à jour avec succès !');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('UPDATE AD CRASH: '.$e->getMessage(), [
                'ad_id' => $ad->id ?? null,
                'exception' => get_class($e),
                'file' => $e->getFile().':'.$e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->withErrors(['general' => 'Erreur serveur: '.$e->getMessage()])->withInput();
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    /**
     * Supprimer une photo spécifique d'une annonce.
     */
    public function deletePhoto(Ad $ad, $index)
    {
        if (Auth::id() !== $ad->user_id) {
            abort(403);
        }

        $photos = $ad->photos ?? [];
        $index = (int) $index;

        if (! isset($photos[$index])) {
            return response()->json(['error' => 'Photo introuvable.'], 404);
        }

        try {
            $defaultDisk = config('filesystems.default', 'public');
            Storage::disk($defaultDisk)->delete($photos[$index]);
        } catch (\Exception $e) {
            Log::warning('Impossible de supprimer la photo du stockage: '.$e->getMessage(), [
                'ad_id' => $ad->id,
                'path' => $photos[$index],
            ]);
        }

        array_splice($photos, $index, 1);
        $ad->photos = $photos;
        $ad->save();

        return response()->json(['success' => true]);
    }

    public function destroy(Ad $ad)
    {
        // Vérifier que l'utilisateur est propriétaire ou admin
        if (Auth::id() !== $ad->user_id && ! Auth::user()?->hasAdminPrivilege('manage_ads')) {
            abort(403);
        }

        // Supprimer l'annonce effacerait ses commandes : on ne le fait jamais
        // tant qu'une commande est en cours ou doit être conservée.
        if ($ad->hasOpenOrders()) {
            // On mène directement à la commande, dans « Mes commandes » : ses boutons n'existent que là.
            $openOrder = $ad->serviceOrders()->whereIn('status', ServiceOrder::OPEN_STATUSES)
                ->where(fn ($orders) => $orders->where('buyer_id', Auth::id())->orWhere('seller_id', Auth::id()))
                ->oldest('id')->first();
            if (! $openOrder) {
                return redirect()->back()->with('info', 'Cette annonce porte une commande en cours : elle ne peut pas être supprimée. Terminez ou annulez d’abord la commande.');
            }

            $openOrder->setRelation('ad', $ad);
            $undo = $openOrder->status === ServiceOrder::STATUS_PENDING_ACCEPTANCE ? 'Refusez' : 'Annulez';
            $message = $openOrder->isReservationOnDemand()
                ? 'Cette demande a été réservée par erreur, comme si c’était une offre. '.$undo.' cette réservation ci-dessous : vous pourrez ensuite supprimer la demande.'
                : 'Cette annonce porte une commande en cours. Terminez-la ou annulez-la ci-dessous : vous pourrez ensuite supprimer l’annonce.';

            return redirect()->to(route('service-orders.index').'#order-'.$openOrder->id)->with('info', $message);
        }
        if ($ad->hasKeptOrders()) {
            $ad->update(['status' => 'inactive']);

            return redirect()->back()->with('info', 'Cette annonce porte une commande terminée : elle est retirée de la publication, mais conservée avec l’historique de la commande.');
        }

        // Depuis la page de l'annonce, « retour » mènerait à une page qui n'existe plus.
        $cameFromAdPage = rtrim(url()->previous(), '/') === rtrim(route('ads.show', $ad), '/');
        $ad->delete();

        return $cameFromAdPage
            ? redirect()->route('feed')->with('info', 'Annonce supprimée.')
            : redirect()->back()->with('success', 'Annonce supprimée avec succès.');
    }

    public function archive(Ad $ad)
    {
        if (Auth::id() !== $ad->user_id) {
            abort(403);
        }

        if ($ad->status !== 'active') {
            return redirect()->back()->with('info', 'Cette annonce n’est déjà plus publiée.');
        }

        $ad->update(['status' => 'inactive']);

        return redirect()->back()->with('success', 'Annonce mise hors ligne. Elle n’apparaît plus dans les résultats.');
    }

    public function republish(Ad $ad)
    {
        if (Auth::id() !== $ad->user_id) {
            abort(403);
        }

        $isExpired = $ad->expires_at && $ad->expires_at->isPast();
        if ($ad->status === 'active' && ! $isExpired) {
            return redirect()->back()->with('info', 'Cette annonce est déjà active.');
        }

        if (! MarketplaceCategoryRegistry::isEnabled($ad->main_category, $ad->category)) {
            return redirect()->back()->withErrors([
                'general' => 'Cette catégorie est temporairement indisponible et ne peut pas être republiée.',
            ]);
        }

        if (! Auth::user()->canPublishNewAd()) {
            return redirect()->back()->withErrors([
                'general' => 'Vous avez atteint votre limite d’annonces actives. Archivez-en une avant de republier celle-ci.',
            ]);
        }

        if ($this->adLifecycle->hasRecentDuplicate(
            Auth::id(),
            $ad->title,
            $ad->category,
            $ad->service_type,
            $ad->id
        )) {
            return redirect()->back()->withErrors([
                'general' => 'Une annonce identique est déjà active. Modifiez-la plutôt que de créer un doublon.',
            ]);
        }

        $this->adLifecycle->republish($ad);

        return redirect()->route('ads.show', $ad)->with(
            'success',
            'Annonce republiée pour '.($ad->service_type === 'demande' ? '30 jours' : '90 jours').'.'
        );
    }

    private function canPublishProfessionalOffer(?User $user): bool
    {
        return $user?->canPublishProfessionalOffer() ?? false;
    }

    private function ensureCategoryIsEnabled(array $publicationContext, ?string $category): void
    {
        if (MarketplaceCategoryRegistry::isEnabled($publicationContext['main_category'] ?? null, $category)) {
            return;
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'category' => 'Cette activité est temporairement indisponible. Choisissez une catégorie actuellement ouverte sur la plateforme.',
        ]);
    }

    private function resolvePriceType(Request $request, ?Ad $ad = null, ?string $publicationDomain = null): string
    {
        $type = $request->input('price_type');

        if (in_array($type, ['fixed', 'hourly', 'negotiable'], true)) {
            return $type;
        }

        if ($ad && in_array($ad->price_type, ['fixed', 'hourly', 'negotiable'], true)) {
            return $ad->price_type;
        }

        if ($request->filled('price') || ($ad && $ad->price !== null)) {
            if (in_array($publicationDomain, ['employment', 'ridesharing', 'sale', 'rental', 'lost_found'], true)) {
                return 'fixed';
            }

            return $request->input('service_type') === 'demande' ? 'hourly' : 'fixed';
        }

        return 'negotiable';
    }

    private function normalizedPriceData(Request $request): array
    {
        $priceType = $this->resolvePriceType($request);
        $price = $priceType === 'negotiable' ? null : $request->input('price');

        return [$priceType, $price];
    }

    /**
     * Notifier les professionnels dont le domaine correspond à la catégorie de l'annonce.
     *
     * Pour une demande, seuls les prestataires du même territoire sont prévenus
     * (App\Support\TerritoryResolver) ; un prestataire dont le territoire est
     * inconnu reste prévenu, et une demande au territoire inconnu garde
     * l'ancien comportement. Le nombre réellement prévenu est enregistré dans
     * ads.notified_providers_count.
     */
    public function notifyMatchingProfessionals(Ad $ad): void
    {
        $category = $ad->category;
        if (! $category || $ad->user?->isInvisibleAdmin()) {
            $this->recordNotifiedProviders($ad, 0);

            return;
        }

        $publisher = $ad->user;
        if (! $publisher) {
            Log::warning('Cannot notify professionals: ad #'.$ad->id.' has no associated user.');
            $this->recordNotifiedProviders($ad, 0);

            return;
        }

        // Trouver les pros ayant cette catégorie dans leurs services actifs (main_category OU subcategory)
        $matchingUserIds = UserService::where('is_active', true)
            ->where(function ($q) use ($category) {
                $q->where('main_category', $category)
                    ->orWhere('subcategory', $category);
            })
            ->where('user_id', '!=', $ad->user_id)
            ->pluck('user_id')
            ->unique();

        // Comptes de l'ancien parcours, sans aucune compétence enregistrée : leurs
        // catégories de profil font foi. Pour les autres, seules les compétences
        // actives comptent (App\Services\ProviderSkills) : une compétence supprimée
        // ou en pause ne déclenche plus de notification.
        $proUsers = User::where('id', '!=', $ad->user_id)
            ->where(function ($q) {
                $q->where('user_type', 'professionnel')
                    ->orWhere('is_service_provider', true);
            })
            ->whereDoesntHave('services')
            ->where('pro_notifications_realtime', true)
            ->get()
            ->filter(function ($user) use ($category) {
                $proCategories = $user->pro_service_categories ?? [];
                $subCategories = $user->service_subcategories ?? [];

                return in_array($category, $proCategories)
                    || in_array($category, is_array($subCategories) ? $subCategories : []);
            })
            ->pluck('id');

        $allUserIds = $matchingUserIds->merge($proUsers)->unique();

        if ($allUserIds->isEmpty()) {
            $this->recordNotifiedProviders($ad, 0);

            return;
        }

        $candidates = User::withoutInvisibleAdmins()->whereIn('id', $allUserIds)->get();
        $professionals = $this->professionalsInDemandTerritory($ad, $candidates);
        $notifiedCount = 0;

        foreach ($professionals as $pro) {
            try {
                $pro->notify(new NewAdMatchingNotification($ad, $publisher));
                $notifiedCount++;
            } catch (\Exception $e) {
                Log::error('Notification failed for pro #'.$pro->id.' on ad #'.$ad->id.': '.$e->getMessage(), [
                    'exception' => get_class($e),
                    'ad_category' => $category,
                ]);
            }
        }

        $this->recordNotifiedProviders($ad, $notifiedCount);

        if ($notifiedCount > 0) {
            Log::info('Notified '.$notifiedCount.'/'.$professionals->count().' professionals for ad #'.$ad->id.' (category: '.$category.')', [
                'candidates' => $candidates->count(),
                'outside_territory' => $candidates->count() - $professionals->count(),
            ]);
        }
    }

    /**
     * Demande : ne garde que les prestataires du territoire de la demande.
     * Un prestataire au territoire inconnu reste prévenu ; une demande au
     * territoire inconnu, ou une offre, ne filtre personne.
     *
     * @param  Collection<int, User>  $professionals
     * @return Collection<int, User>
     */
    private function professionalsInDemandTerritory(Ad $ad, Collection $professionals): Collection
    {
        if ($ad->service_type !== 'demande' || $professionals->isEmpty()) {
            return $professionals;
        }

        $territories = app(TerritoryResolver::class);
        $demandTerritory = $territories->forAd($ad);
        if ($demandTerritory === null) {
            return $professionals;
        }

        return $professionals->filter(function (User $professional) use ($territories, $demandTerritory) {
            $professionalTerritory = $territories->forUser($professional);

            return $professionalTerritory === null || $professionalTerritory->is($demandTerritory);
        })->values();
    }

    /**
     * Enregistre le nombre de prestataires réellement prévenus, sans toucher
     * updated_at ni déclencher les événements du modèle.
     */
    private function recordNotifiedProviders(Ad $ad, int $count): void
    {
        if (! $ad->exists) {
            return;
        }

        try {
            DB::table($ad->getTable())
                ->where($ad->getKeyName(), $ad->getKey())
                ->update(['notified_providers_count' => $count]);
            $ad->setAttribute('notified_providers_count', $count);
            $ad->syncOriginalAttribute('notified_providers_count');
        } catch (\Throwable $exception) {
            Log::warning('Could not store notified providers count for ad #'.$ad->id.': '.$exception->getMessage());
        }
    }
}
