<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\ProfessionalRealization;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * Afficher le profil de l'utilisateur connecté
     */
    public function show()
    {
        // Forcer le rechargement depuis la base de données
        $user = \App\Models\User::with(['services', 'professionalRealizations'])->where('id', Auth::id())->firstOrFail();
        $user->refresh(); // Force le rafraîchissement des données depuis la DB

        // Récupérer les annonces de l'utilisateur
        $ads = Ad::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->take(6)
            ->get();

        // Statistiques
        $stats = [
            'total_ads' => Ad::where('user_id', $user->id)->count(),
            'active_ads' => Ad::where('user_id', $user->id)->where('status', 'active')->count(),
            'total_views' => Ad::where('user_id', $user->id)->sum('views'),
        ];

        // Vérification en cours
        $verification = \App\Models\IdentityVerification::where('user_id', $user->id)->latest()->first();

        return view('profile.show', compact('user', 'ads', 'stats', 'verification'));
    }

    /**
     * Afficher le formulaire d'édition du profil
     */
    public function edit()
    {
        $user = Auth::user()->load('professionalRealizations');

        return view('profile.edit', compact('user'));
    }

    /**
     * Mettre à jour le profil
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        $providerSetup = \App\Support\ClientSpaceNavigation::inProviderSetup($request, $user);
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'phone' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:20'],
            'bio' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:500'],
            'country' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:100', Rule::in(array_keys(config('locations.countries', [])))],
            'city' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:100'],
            'address' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:500'],
            'postal_code' => [$providerSetup ? 'required' : 'nullable', 'string', 'max:30'],
            'profession' => 'nullable|string|max:255',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'avatar_cropped' => 'nullable|string|max:7000000',
            'hourly_rate' => 'nullable|numeric|min:0|max:999',
            'show_hourly_rate' => 'nullable',
            'professional_realization_photos' => ['nullable', 'array', 'max:6'],
            'professional_realization_photos.*' => ['image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'professional_realization_captions' => ['nullable', 'array', 'max:6'],
            'professional_realization_captions.*' => ['nullable', 'string', 'max:140'],
            'realization_captions' => ['nullable', 'array', 'max:6'],
            'realization_captions.*' => ['nullable', 'string', 'max:140'],
        ];

        if ($providerSetup && blank($user->avatar) && ! $request->filled('avatar_cropped')) {
            $rules['avatar'] = 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120';
        }
        $request->validate($rules, [
            'avatar.required' => 'Ajoutez une photo ou un logo pour votre profil prestataire.',
        ]);

        $realizationPhotos = array_values($request->file('professional_realization_photos', []));
        $realizationCaptions = (array) $request->input('realization_captions', []);
        if ($realizationCaptions !== []) {
            $ownedIds = $user->professionalRealizations()->pluck('id')->map(fn ($id) => (string) $id)->all();
            foreach (array_keys($realizationCaptions) as $id) {
                if (! $user->isServiceProvider() || ! in_array((string) $id, $ownedIds, true)) {
                    return back()->withErrors(['realization_captions' => 'Vous ne pouvez modifier que les légendes de vos propres réalisations.'])->withInput();
                }
            }
        }
        if ($realizationPhotos !== []) {
            if (! $user->isServiceProvider()) {
                return back()->withErrors([
                    'professional_realization_photos' => 'La galerie de réalisations est réservée aux profils prestataires.',
                ])->withInput();
            }

            $remainingSlots = max(0, 6 - $user->professionalRealizations()->count());
            if (count($realizationPhotos) > $remainingSlots) {
                return back()->withErrors([
                    'professional_realization_photos' => "Vous pouvez afficher 6 réalisations maximum. Il vous reste {$remainingSlots} emplacement(s).",
                ])->withInput();
            }
        }

        $data = $request->only([
            'name',
            'email',
            'phone',
            'bio',
            'country',
            'city',
            'address',
            'postal_code',
            'profession',
        ]);
        $previousAvatar = $user->avatar;
        $newAvatarDisk = null;

        // Gérer le tarif horaire (prestataires uniquement)
        if ($user->user_type === 'professionnel' || $user->is_service_provider || $user->hasActiveProSubscription() || $user->hasCompletedProOnboarding()) {
            $data['hourly_rate'] = $request->filled('hourly_rate') ? $request->hourly_rate : null;
            $data['show_hourly_rate'] = $request->has('show_hourly_rate') ? true : false;
        }

        // Gérer l'upload d'avatar
        if ($request->filled('avatar_cropped')) {
            try {
                $defaultDisk = config('filesystems.default', 'public');
                $diskDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');
                $rawImage = (string) $request->input('avatar_cropped');

                if (! preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/', $rawImage)) {
                    return back()->withErrors(['avatar' => 'Format d\'image recadrée invalide.'])->withInput();
                }

                [$meta, $content] = explode(',', $rawImage, 2);
                $binary = base64_decode($content, true);

                if ($binary === false) {
                    return back()->withErrors(['avatar' => 'Impossible de traiter l\'image recadrée.'])->withInput();
                }

                if (strlen($binary) > (5 * 1024 * 1024)) {
                    return back()->withErrors(['avatar' => 'L\'image recadrée est trop volumineuse (max 5 Mo).'])->withInput();
                }

                $imageInfo = @getimagesizefromstring($binary);
                $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];
                if ($imageInfo === false || ! in_array($imageInfo['mime'] ?? null, $allowedMimeTypes, true)) {
                    return back()->withErrors(['avatar' => 'Le contenu de l\'image recadrée est invalide.'])->withInput();
                }

                Log::info('Avatar cropped upload — disk: '.$defaultDisk.', driver: '.$diskDriver, [
                    'user_id' => $user->id,
                    'file_size' => strlen($binary),
                ]);

                $extension = match ($imageInfo['mime']) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
                $path = 'avatars/'.Str::uuid().'.'.$extension;
                $saved = Storage::disk($defaultDisk)->put($path, $binary);

                if (! $saved) {
                    Log::error('Avatar cropped put() returned false', [
                        'user_id' => $user->id,
                        'disk' => $defaultDisk,
                    ]);

                    return back()->withErrors(['avatar' => 'Erreur lors du téléchargement de la photo. Veuillez réessayer.'])->withInput();
                }

                $data['avatar'] = $path;
                $newAvatarDisk = $defaultDisk;
            } catch (\Exception $e) {
                Log::error('Erreur upload avatar recadré: '.$e->getMessage(), [
                    'user_id' => $user->id,
                    'exception' => get_class($e),
                    'trace' => $e->getTraceAsString(),
                ]);

                return back()->withErrors(['avatar' => 'Erreur lors du téléchargement de la photo. Veuillez réessayer.'])->withInput();
            }
        } elseif ($request->hasFile('avatar')) {
            try {
                $defaultDisk = config('filesystems.default', 'public');
                $diskDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');

                Log::info('Avatar upload — disk: '.$defaultDisk.', driver: '.$diskDriver, [
                    'user_id' => $user->id,
                    'file_size' => $request->file('avatar')->getSize(),
                    'mime_type' => $request->file('avatar')->getMimeType(),
                ]);

                $path = $request->file('avatar')->store('avatars', $defaultDisk);

                if ($path) {
                    Log::info('Avatar stored successfully', ['user_id' => $user->id, 'path' => $path]);
                    $data['avatar'] = $path;
                    $newAvatarDisk = $defaultDisk;
                } else {
                    Log::error('Avatar store() returned empty path', [
                        'user_id' => $user->id,
                        'disk' => $defaultDisk,
                        'driver' => $diskDriver,
                    ]);

                    return back()->withErrors(['avatar' => 'Erreur lors du téléchargement de la photo. Veuillez réessayer.'])->withInput();
                }
            } catch (\Exception $e) {
                Log::error('Erreur upload avatar: '.$e->getMessage(), [
                    'user_id' => $user->id,
                    'exception' => get_class($e),
                    'trace' => $e->getTraceAsString(),
                ]);

                return back()->withErrors(['avatar' => 'Erreur lors du téléchargement de la photo. Veuillez réessayer.'])->withInput();
            }
        }

        $user->update($data);

        // L'ancien fichier n'est supprimé qu'après l'enregistrement réussi du nouveau.
        // Ainsi, une panne du stockage ne casse jamais la photo déjà utilisée par le profil.
        if ($newAvatarDisk
            && $previousAvatar
            && $previousAvatar !== ($data['avatar'] ?? null)
            && ! str_starts_with($previousAvatar, 'http')) {
            try {
                Storage::disk($newAvatarDisk)->delete($previousAvatar);
            } catch (\Exception $e) {
                Log::warning('Impossible de supprimer l\'ancien avatar après remplacement: '.$e->getMessage(), [
                    'user_id' => $user->id,
                    'avatar' => $previousAvatar,
                ]);
            }
        }

        if ($realizationPhotos !== []) {
            $defaultDisk = config('filesystems.default', 'public');
            $nextPosition = ((int) $user->professionalRealizations()->max('position')) + 1;
            $storedPaths = [];
            $createdIds = [];

            try {
                foreach ($realizationPhotos as $photoIndex => $photo) {
                    $path = $photo->store('professional-realizations/'.$user->id, $defaultDisk);
                    if (! $path) {
                        throw new \RuntimeException('Le stockage de la réalisation a échoué.');
                    }

                    $storedPaths[] = $path;
                    $createdIds[] = $user->professionalRealizations()->create([
                        'photo_path' => $path,
                        'position' => $nextPosition++,
                        'caption' => trim((string) $request->input('professional_realization_captions.'.$photoIndex)) ?: null,
                    ])->id;
                }
            } catch (\Throwable $e) {
                ProfessionalRealization::query()->whereIn('id', $createdIds)->delete();
                Storage::disk($defaultDisk)->delete($storedPaths);
                Log::error('Erreur upload des réalisations professionnelles: '.$e->getMessage(), [
                    'user_id' => $user->id,
                    'exception' => get_class($e),
                ]);

                return back()->withErrors([
                    'professional_realization_photos' => 'Impossible d’ajouter les photos de réalisations. Veuillez réessayer.',
                ])->withInput();
            }
        }

        foreach ($realizationCaptions as $id => $caption) {
            $user->professionalRealizations()->whereKey($id)->update(['caption' => trim((string) $caption) ?: null]);
        }

        // Réévaluer les prérequis après l'enregistrement, sans changer le statut du compte.
        if ($providerSetup) {
            return redirect()->route('service-provider.start');
        }

        // Rediriger vers le profil public si c'est la page d'origine
        $referer = $request->headers->get('referer', '');
        if (! $user->isInvisibleAdmin() && str_contains($referer, '/user/')) {
            return redirect()->route('profile.public', $user->id)
                ->with('success', 'Profil mis à jour avec succès !');
        }

        return redirect()->route('profile.show')
            ->with('success', 'Profil mis à jour avec succès !');
    }

    /**
     * Retirer la photo de profil : le profil affiche alors l'initiale du nom.
     * Le fichier n'est effacé qu'après l'enregistrement du retrait.
     */
    public function destroyAvatar(Request $request)
    {
        $user = Auth::user();
        $previousAvatar = $user->avatar;

        // Le retrait est mémorisé : une connexion par Google ou Facebook ne remet pas la photo du compte social.
        $user->forceFill(['avatar' => null, 'avatar_removed_at' => now()])->save();

        if ($previousAvatar) {

            // Une photo reprise d'un compte Google ou Facebook est une adresse externe : rien à effacer chez nous.
            if (! str_starts_with($previousAvatar, 'http')) {
                try {
                    Storage::disk(config('filesystems.default', 'public'))->delete($previousAvatar);
                } catch (\Throwable $e) {
                    Log::warning('Impossible d’effacer la photo de profil retirée : '.$e->getMessage(), ['user_id' => $user->id]);
                }
            }
        }

        $target = $request->input('return') === 'pro' && \Illuminate\Support\Facades\Route::has('pro.profile.edit')
            ? route('pro.profile.edit')
            : route('profile.edit').'#profile-photo-section';

        return redirect()->to($target)->with('success', 'Votre photo de profil a été supprimée.');
    }

    /**
     * Remplacer la photo d'une réalisation, en gardant sa place et sa légende.
     */
    public function replaceProfessionalRealization(Request $request, ProfessionalRealization $professionalRealization)
    {
        abort_unless((int) $professionalRealization->user_id === (int) Auth::id(), 403);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ], [
            'photo.required' => 'Choisissez la nouvelle photo.',
            'photo.image' => 'Le fichier choisi n’est pas une image.',
            'photo.mimes' => 'Formats acceptés : JPG, PNG ou WebP.',
            'photo.max' => 'La photo dépasse 5 Mo.',
        ]);

        $disk = config('filesystems.default', 'public');
        $path = $request->file('photo')->store('professional-realizations/'.Auth::id(), $disk);
        if (! $path) {
            return back()->withErrors(['professional_realization_photos' => 'Impossible de remplacer la photo. Veuillez réessayer.']);
        }

        $previousPath = $professionalRealization->photo_path;
        $professionalRealization->update(['photo_path' => $path]);
        $this->deleteRealizationFile($disk, $previousPath);

        return redirect()->to(route('profile.edit').'#profile-realizations')
            ->with('success', 'La photo de réalisation a été remplacée.');
    }

    private function deleteRealizationFile(string $disk, ?string $path): void
    {
        if (! $path) {
            return;
        }
        try {
            Storage::disk($disk)->delete($path);
        } catch (\Throwable $e) {
            Log::warning('Impossible de supprimer une ancienne photo de réalisation : '.$e->getMessage());
        }
    }

    /**
     * Retirer une photo de réalisation du profil du prestataire.
     */
    public function destroyProfessionalRealization(ProfessionalRealization $professionalRealization)
    {
        abort_unless((int) $professionalRealization->user_id === (int) Auth::id(), 403);

        $user = Auth::user();
        $professionalRealization->delete();

        $user->professionalRealizations()
            ->get()
            ->values()
            ->each(function (ProfessionalRealization $realization, int $index): void {
                if ((int) $realization->position !== $index + 1) {
                    $realization->update(['position' => $index + 1]);
                }
            });

        return back()->with('success', 'La photo de réalisation a été supprimée.');
    }

    /**
     * Sauvegarder les catégories et sous-catégories d'activité (modal post-connexion)
     */
    public function saveCategories(Request $request)
    {
        $request->validate([
            'service_category' => 'required|string|max:255',
            'service_subcategories' => 'required|array|min:1',
            'service_subcategories.*' => 'string|max:255',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:255',
            'pro_intervention_radius' => 'nullable|integer|min:1|max:200',
        ]);

        $user = Auth::user();

        // Mode additif : fusionner les nouvelles catégories/sous-catégories avec les existantes
        $existingCategory = $user->service_category;
        $newCategory = $request->input('service_category');

        // Si l'utilisateur avait déjà une catégorie différente, on garde les deux (séparées par virgule)
        if ($existingCategory && $existingCategory !== $newCategory) {
            $existingCats = array_map('trim', explode(',', $existingCategory));
            if (! in_array($newCategory, $existingCats)) {
                $existingCats[] = $newCategory;
            }
            // La colonne est un varchar(255) : PostgreSQL refuse une valeur plus longue.
            $kept = [];
            foreach ($existingCats as $cat) {
                if (mb_strlen(implode(', ', [...$kept, $cat])) <= 255) {
                    $kept[] = $cat;
                }
            }
            $user->service_category = implode(', ', $kept);
        } else {
            $user->service_category = $newCategory;
        }

        // Fusionner les sous-catégories existantes avec les nouvelles
        $existingSubcategories = $user->service_subcategories ?? [];
        $newSubcategories = $request->input('service_subcategories');
        $mergedSubcategories = array_values(array_unique(array_merge(
            is_array($existingSubcategories) ? $existingSubcategories : [],
            is_array($newSubcategories) ? $newSubcategories : []
        )));
        $user->service_subcategories = $mergedSubcategories;

        // Ne remplacer la profession que si elle n'est pas déjà définie
        if (empty($user->profession)) {
            $user->profession = $newSubcategories[0] ?? null;
        }

        if ($request->filled('address')) {
            $user->address = $request->input('address');
        }
        if ($request->filled('city')) {
            $user->city = $request->input('city');
        }
        if ($request->filled('pro_intervention_radius')) {
            $user->pro_intervention_radius = $request->input('pro_intervention_radius');
        }

        $user->save();

        // Membre qui a déjà des compétences enregistrées : les métiers choisis ici
        // en deviennent, et le profil est recalculé à partir d'elles.
        app(\App\Services\ProviderSkills::class)->adoptSelections(
            $user,
            [$newCategory],
            is_array($newSubcategories) ? array_values($newSubcategories) : []
        );

        return response()->json(['success' => true, 'message' => 'Vos nouvelles informations ont été ajoutées à votre profil. Les données précédentes ont été conservées.']);
    }

    /**
     * Afficher le profil public d'un utilisateur
     */
    public function publicProfile($id)
    {
        // Forcer le rechargement depuis la base de données (sans cache)
        $user = \App\Models\User::with([
            'services' => fn ($query) => $query
                ->where('is_active', true)
                ->orderByDesc('is_verified')
                ->orderBy('subcategory'),
            'professionalRealizations',
        ])->where('id', $id)->firstOrFail();

        $canViewPrivateProfile = Auth::check()
            && (Auth::id() === $user->id || Auth::user()->hasAdminPrivilege('manage_users'));
        abort_if($user->isInvisibleAdmin() || (! $user->profile_public && ! $canViewPrivateProfile), 404);
        abort_if(! $canViewPrivateProfile && (! $user->is_active || in_array($user->id, Ad::hiddenAuthorIds())), 404);

        // Compter la vue du profil. Le service ecarte l'auteur du profil, les
        // robots, et ne compte qu'une fois par visiteur et par jour : un simple
        // rafraichissement de la page ne fait plus monter le compteur.
        app(\App\Services\ProfileViewCounter::class)->record($user, Auth::user(), request());

        // Ne jamais remettre en avant une publication expirée ou appartenant
        // à une verticale désactivée depuis le profil public.
        $activeAds = Ad::marketplaceActive()->where('user_id', $user->id);
        if (! $canViewPrivateProfile) {
            $activeAds->where('visibility', 'public');
        }
        $ads = (clone $activeAds)
            ->orderBy('created_at', 'desc')
            ->paginate(12);

        $completedServicesCount = ServiceOrder::query()
            ->where('seller_id', $user->id)
            ->where('status', ServiceOrder::STATUS_COMPLETED)
            ->where('payment_status', ServiceOrder::PAYMENT_RELEASED)
            ->count();

        // Statistiques publiques
        $stats = [
            'total_ads' => (clone $activeAds)->count(),
            'active_offers' => (clone $activeAds)->where('service_type', 'offre')->count(),
            'completed_services' => $completedServicesCount,
            'member_since' => $user->created_at->format('M Y'),
        ];

        $verifiedReviews = $user->verifiedReviewsReceived();
        $reviews = (clone $verifiedReviews)
            ->with(['reviewer' => fn ($users) => $users->withoutInvisibleAdmins(), 'serviceOrder.ad' => fn ($ads) => $ads->excludingHiddenAuthors()])
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get();

        $ratingCount = (clone $verifiedReviews)->count();
        $ratingAverage = (clone $verifiedReviews)->avg('rating');
        $ratingAverage = $ratingAverage ? round($ratingAverage, 1) : 0;

        $reviewableOrder = null;
        if (Auth::check() && Auth::id() !== $user->id) {
            $reviewableOrder = ServiceOrder::query()
                ->where('status', ServiceOrder::STATUS_COMPLETED)
                ->where('payment_status', ServiceOrder::PAYMENT_RELEASED)
                ->where(function ($query) use ($user) {
                    $query->where(function ($pair) use ($user) {
                        $pair->where('buyer_id', Auth::id())->where('seller_id', $user->id);
                    })->orWhere(function ($pair) use ($user) {
                        $pair->where('seller_id', Auth::id())->where('buyer_id', $user->id);
                    });
                })
                ->latest('released_at')
                ->first();
        }

        return view('profile.public', compact('user', 'ads', 'stats', 'reviews', 'ratingCount', 'ratingAverage', 'reviewableOrder'));
    }

    /**
     * Enregistrer un partage de profil public sans permettre l'inflation du compteur.
     */
    public function recordShare(Request $request, $id)
    {
        $validated = $request->validate([
            'platform' => ['required', Rule::in([
                'native', 'copy', 'facebook', 'x', 'linkedin', 'whatsapp', 'telegram', 'email',
            ])],
        ]);

        $user = User::query()->findOrFail($id);
        abort_unless($user->hasPublicProfile(), 404);

        $sessionKey = 'shared_profile_'.$user->id;
        $alreadyShared = $request->session()->has($sessionKey);

        if (! $alreadyShared) {
            $user->increment('profile_shares');
            $request->session()->put($sessionKey, [
                'platform' => $validated['platform'],
                'shared_at' => now()->toIso8601String(),
            ]);
        }

        return response()->json([
            'success' => true,
            'already_shared' => $alreadyShared,
            'profile_shares' => (int) $user->fresh()->profile_shares,
        ]);
    }
}
