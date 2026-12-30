<?php

namespace App\Http\Controllers;

use App\Mail\AdminTestMail;
use App\Mail\ContactMessageReply;
use App\Models\Ad;
use App\Models\Advertisement;
use App\Models\BlockedEmail;
use App\Models\ContactMessage;
use App\Models\IdentityVerification;
use App\Models\ProSubscription;
use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AccountStatusNotification;
use App\Notifications\AdminReplyNotification;
use App\Services\ProviderSubscriptionService;
use App\Support\MarketplaceCategoryRegistry;
use App\Support\PlatformFeatures;
use App\Support\ProviderSubscriptionPlans;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AdminController extends Controller
{
    public function __construct(private ProviderSubscriptionService $providerSubscriptionService)
    {
        $this->middleware('admin');
    }

    // Tableau de bord admin
    public function dashboard()
    {
        $stats = [
            'total_users' => User::count(),
            'total_ads' => Ad::count(),
            'active_ads' => Ad::where('status', 'active')->count(),
            'pending_ads' => Ad::where('status', 'pending')->count(),
            'new_users_today' => User::whereDate('created_at', today())->count(),
            'verified_users' => User::withVerifiedProfileBadge()->count(),
            'pending_verifications' => IdentityVerification::where('status', 'pending')->where('payment_status', 'paid')->count(),
        ];

        // Graphique des inscriptions (7 derniers jours)
        $registrations = User::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as count')
        )
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Dernières inscriptions
        $latestUsers = User::latest()->take(10)->get();

        // Dernières annonces
        $latestAds = Ad::with('user')->latest()->take(10)->get();

        // Dernières vérifications en attente
        $pendingVerifications = IdentityVerification::with('user')
            ->where('status', 'pending')
            ->where('payment_status', 'paid')
            ->latest('submitted_at')
            ->take(5)
            ->get();

        $mailSummary = $this->buildMailConfigSummary();

        return view('admin.dashboard', compact('stats', 'registrations', 'latestUsers', 'latestAds', 'pendingVerifications', 'mailSummary'));
    }

    /**
     * Exporte un instantané exploitable des principales données de pilotage.
     */
    public function exportData()
    {
        $filename = 'prokejem-export-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'wb');

            // BOM UTF-8 pour conserver les accents lors de l'ouverture dans Excel.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Type', 'ID', 'Nom ou titre', 'E-mail', 'Statut', 'Détail', 'Créé le'], ';');

            User::withTrashed()->orderBy('id')->chunkById(500, function ($users) use ($output): void {
                foreach ($users as $user) {
                    $this->writeCsvRow($output, [
                        'Utilisateur',
                        $user->id,
                        $user->name,
                        $user->email,
                        $user->trashed() ? 'Supprimé' : ($user->is_active ? 'Actif' : 'Inactif'),
                        $user->is_verified ? 'Profil vérifié' : 'Profil non vérifié',
                        $user->created_at?->format('d/m/Y H:i:s'),
                    ]);
                }
            });

            Ad::with(['user' => fn ($query) => $query->withTrashed()])
                ->orderBy('id')
                ->chunkById(500, function ($ads) use ($output): void {
                    foreach ($ads as $ad) {
                        $this->writeCsvRow($output, [
                            'Annonce',
                            $ad->id,
                            $ad->title,
                            $ad->user?->email,
                            $ad->status,
                            $ad->category,
                            $ad->created_at?->format('d/m/Y H:i:s'),
                        ]);
                    }
                });

            IdentityVerification::with(['user' => fn ($query) => $query->withTrashed()])
                ->orderBy('id')
                ->chunkById(500, function ($verifications) use ($output): void {
                    foreach ($verifications as $verification) {
                        $this->writeCsvRow($output, [
                            'Vérification',
                            $verification->id,
                            $verification->user?->name ?? 'Compte supprimé',
                            $verification->user?->email,
                            $verification->status,
                            'Paiement : '.($verification->payment_status ?? 'non renseigné'),
                            $verification->created_at?->format('d/m/Y H:i:s'),
                        ]);
                    }
                });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralise les formules CSV afin qu'une valeur utilisateur ne soit pas
     * exécutée par Excel ou un autre tableur lors de l'ouverture de l'export.
     */
    private function writeCsvRow($output, array $row): void
    {
        $safeRow = array_map(function ($value): string {
            $value = (string) ($value ?? '');

            return preg_match('/^[=+\-@\t\r]/u', $value) ? "'".$value : $value;
        }, $row);

        fputcsv($output, $safeRow, ';');
    }

    // Liste des utilisateurs
    public function users(Request $request)
    {
        // Deux listes : particuliers et professionnels. « tous » sert à la
        // recherche d'un compte depuis la page des administrateurs.
        $liste = $request->query('liste');
        if (! in_array($liste, ['particuliers', 'professionnels', 'tous'], true)) {
            // Anciens liens filtrés par type (?user_type=professionnel).
            $liste = in_array($request->query('user_type'), User::PROFESSIONAL_USER_TYPES, true)
                ? 'professionnels'
                : 'particuliers';
        }

        // Nombre d'inscrits de chaque liste, compté dans la table, sans filtre.
        $registeredCounts = [
            'particuliers' => User::particuliers()->count(),
            'professionnels' => User::professionnels()->count(),
        ];

        $hasFilters = $request->filled('search') || $request->filled('role') || $request->filled('status');
        $matchingCounts = $hasFilters ? [
            'particuliers' => $this->filteredUsersQuery($request)->particuliers()->count(),
            'professionnels' => $this->filteredUsersQuery($request)->professionnels()->count(),
        ] : null;

        $query = $this->filteredUsersQuery($request)->withCount('ads');
        if ($liste === 'particuliers') {
            $query->particuliers();
        } elseif ($liste === 'professionnels') {
            $query->professionnels();
        }

        $users = $query->latest()->paginate(20)
            ->appends($request->only(['search', 'role', 'status']) + ['liste' => $liste]);

        return view('admin.users.index', compact('users', 'liste', 'registeredCounts', 'matchingCounts'));
    }

    /** Utilisateurs correspondant à la recherche et aux filtres de la page. */
    private function filteredUsersQuery(Request $request)
    {
        $query = User::query();

        // Recherche par nom ou email
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        // Filtre par rôle
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // Filtre par statut
        if ($request->filled('status')) {
            switch ($request->status) {
                case 'verified':
                    $query->withVerifiedProfileBadge();
                    break;
                case 'unverified':
                    $query->withoutVerifiedProfileBadge();
                    break;
                case 'active':
                    $query->where('is_active', true);
                    break;
                case 'inactive':
                    $query->where('is_active', false);
                    break;
            }
        }

        return $query;
    }

    // Voir un utilisateur
    /** Types de transaction qui sont un paiement fait par le membre (ni versement reçu, ni remboursement). */
    private const USER_PAYMENT_TYPES = [
        'SUBSCRIPTION', 'AD_BOOST', 'AD_REFRESH', 'AD_URGENT', 'IDENTITY_VERIFICATION',
        'POINTS', 'DOCUMENT_CREDITS', 'SERVICE_ORDER_PAYMENT',
    ];

    public function showUser($id)
    {
        $user = User::with('ads')->findOrFail($id);

        return response()->view('admin.users.show', [
            'showSecurity' => \App\Support\AdminAccess::allows(request()->user(), 'admin.security-activity') && ! $user->isAdmin(),
            'user' => $user,
            'providerSubscription' => $user->subscriptionForManagement()
                ?? $user->proSubscriptions()->latest('id')->first(),
            'adminPrivilegeCatalog' => config('admin.privileges', []),
            'viewerIsPrincipalAdmin' => $this->isPrincipalAdmin(),
            // Entreprise, profil prestataire, localisation, compte : seules les valeurs enregistrées.
            'profileSections' => \App\Support\AdminUserProfile::sections($user),
            // Abonnements et achats du compte : tout vient des tables, rien n’est estimé.
            'subscriptionHistory' => $user->proSubscriptions()->latest('id')->take(10)->get(),
            'userTransactions' => $user->transactions()->latest('id')->take(15)->get(),
            'userTransactionsCount' => $user->transactions()->count(),
            'userPaidTotal' => (float) $user->transactions()->where('status', 'completed')
                ->whereIn('type', self::USER_PAYMENT_TYPES)->sum('amount'),
            'ordersPlacedCount' => $user->serviceOrdersPlaced()->count(),
            'ordersReceivedCount' => $user->serviceOrdersReceived()->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    // Mettre à jour un utilisateur
    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$id,
            'phone' => 'nullable|string|max:20',
            'role' => 'nullable|in:user,admin,moderator',
        ]);

        // Le compte de l'administrateur principal est protégé côté serveur,
        // pas seulement masqué dans l'interface.
        if ($user->isPrincipalAdmin()) {
            return back()->with('error', 'Le compte de l’administrateur principal ne peut pas être modifié ici.');
        }
        abort_unless(auth()->user()->canManageMember($user), 403);

        // Nommer ou destituer un administrateur est réservé à l'administrateur
        // principal : un autre administrateur ne peut pas changer un rôle.
        $currentRole = $user->role ?? 'user';
        $requestedRole = $validated['role'] ?? $currentRole;
        if ($requestedRole !== $currentRole && ! $this->isPrincipalAdmin()) {
            return back()->with('error', 'Seul l’administrateur principal peut modifier le rôle d’un compte.');
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? $user->phone;
        $user->role = $requestedRole;
        if ($requestedRole !== 'admin' || $currentRole !== 'admin') {
            $user->admin_privileges = null;
        }

        $newVerifiedStatus = $request->boolean('is_verified');
        $oldVerifiedStatus = (bool) $user->is_verified;
        $user->is_verified = $newVerifiedStatus;

        // Synchroniser les champs identity_verified / pro_verified avec is_verified
        if ($newVerifiedStatus && ! $oldVerifiedStatus) {
            // Admin marque comme vérifié → activer tous les flags
            $user->identity_verified = true;
            $user->identity_verified_at = now();
            $user->pro_verified = true;
            $user->pro_verified_at = now();
        } elseif (! $newVerifiedStatus && $oldVerifiedStatus) {
            // Admin retire la vérification → réinitialiser tous les flags
            $user->identity_verified = false;
            $user->identity_verified_at = null;
            $user->pro_verified = false;
            $user->pro_verified_at = null;

            // Aussi révoquer la vérification active si elle existe
            $activeVerification = \App\Models\IdentityVerification::where('user_id', $user->id)
                ->where('status', 'approved')
                ->first();
            if ($activeVerification) {
                $activeVerification->update([
                    'status' => 'rejected',
                    'rejection_reason' => 'Vérification révoquée par l\'administrateur.',
                    'reviewed_at' => now(),
                    'reviewed_by' => \Auth::id(),
                ]);
            }
        }

        $wasActive = (bool) $user->is_active;
        $user->is_active = $request->boolean('is_active');
        $user->save();

        // Le membre est prévenu de chaque changement réel de son statut.
        if ($newVerifiedStatus !== $oldVerifiedStatus) {
            AccountStatusNotification::dispatch($user, $newVerifiedStatus ? 'account_verified' : 'account_unverified');
        }
        if ((bool) $user->is_active !== $wasActive) {
            AccountStatusNotification::dispatch($user, $user->is_active ? 'account_reactivated' : 'account_deactivated');
        }
        if ($requestedRole !== $currentRole && $requestedRole === 'admin') {
            AccountStatusNotification::dispatch($user, 'admin_promoted', ['privileges' => $user->adminPrivilegeList()]);
        } elseif ($requestedRole !== $currentRole && $currentRole === 'admin') {
            AccountStatusNotification::dispatch($user, 'admin_revoked');
        }

        return back()->with('success', 'Utilisateur mis à jour avec succès');
    }

    // Supprimer un utilisateur
    public function deleteUser($id)
    {
        $user = User::findOrFail($id);

        if ($user->isPrincipalAdmin()) {
            return back()->with('error', 'Le compte de l’administrateur principal ne peut pas être supprimé.');
        }
        abort_unless(auth()->user()->canManageMember($user), 403);

        if ((int) $user->id === (int) \Auth::id()) {
            return back()->with('error', 'Vous ne pouvez pas supprimer votre propre compte depuis l’administration.');
        }

        if ($user->hasOpenServiceOrders()) {
            return back()->with('error', 'Ce compte a une commande en cours (à payer, payée ou en litige) : réglez d’abord la commande avant de supprimer le compte.');
        }

        $user->delete();

        return redirect()->route('admin.users')->with('success', 'Utilisateur supprimé avec succès');
    }

    // Liste des annonces
    public function ads(Request $request)
    {
        $query = Ad::with('user');

        // Filtres
        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('service_type')) {
            $query->where('service_type', $request->service_type);
        }

        $ads = $query->latest()->paginate(20);

        $stats = [
            'total' => Ad::count(),
            'active' => Ad::where('status', 'active')->count(),
            'pending' => Ad::where('status', 'pending')->count(),
            'rejected' => Ad::where('status', 'rejected')->count(),
        ];

        return view('admin.ads.index', compact('ads', 'stats'));
    }

    // Voir une annonce
    public function showAd($id)
    {
        $ad = Ad::with('user')->findOrFail($id);

        return view('admin.ads.show', compact('ad'));
    }

    // Mettre à jour une annonce
    public function updateAd(Request $request, $id)
    {
        $ad = Ad::findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:active,pending,rejected,expired',
        ]);

        $ad->status = $validated['status'];
        $ad->save();

        return back()->with('success', 'Annonce mise à jour avec succès');
    }

    // Supprimer une annonce
    public function deleteAd($id)
    {
        $ad = Ad::findOrFail($id);

        // Une annonce qui porte une commande à conserver est dépubliée, jamais supprimée.
        if ($ad->hasKeptOrders()) {
            $ad->update(['status' => 'inactive']);

            return redirect()->route('admin.ads')->with('success', 'Cette annonce porte une commande : elle est retirée de la publication, mais conservée avec la commande.');
        }

        $ad->delete();

        return redirect()->route('admin.ads')->with('success', 'Annonce supprimée avec succès');
    }

    // ===== GESTION BOOST / URGENT (ADMIN) =====

    /**
     * Liste des annonces boostées et urgentes
     */
    public function boosts(Request $request)
    {
        $query = Ad::with('user')->where('status', 'active');

        // Filtre par type de visibilité
        if ($request->filled('visibility_type')) {
            if ($request->visibility_type === 'boosted') {
                $query->where('is_boosted', true)->where('boost_end', '>', now());
            } elseif ($request->visibility_type === 'urgent') {
                $query->where('is_urgent', true)->where(function ($q) {
                    $q->whereNull('urgent_until')->orWhere('urgent_until', '>', now());
                });
            } elseif ($request->visibility_type === 'expired') {
                $query->where(function ($q) {
                    $q->where(function ($q2) {
                        $q2->where('is_boosted', true)->where('boost_end', '<=', now());
                    })->orWhere(function ($q2) {
                        $q2->where('is_urgent', true)->whereNotNull('urgent_until')->where('urgent_until', '<=', now());
                    });
                });
            }
        } else {
            $query->where(function ($q) {
                $q->where('is_boosted', true)->orWhere('is_urgent', true);
            });
        }

        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }

        $ads = $query->latest()->paginate(20);

        $stats = [
            'active_boosts' => Ad::where('is_boosted', true)->where('boost_end', '>', now())->count(),
            'active_urgents' => Ad::where('is_urgent', true)->where(function ($q) {
                $q->whereNull('urgent_until')->orWhere('urgent_until', '>', now());
            })->count(),
            'expired_boosts' => Ad::where('is_boosted', true)->whereNotNull('boost_end')->where('boost_end', '<=', now())->count(),
            'expired_urgents' => Ad::where('is_urgent', true)->whereNotNull('urgent_until')->where('urgent_until', '<=', now())->count(),
        ];

        return view('admin.boosts.index', compact('ads', 'stats'));
    }

    /**
     * Activer/étendre un boost manuellement (admin)
     */
    public function grantBoost(Request $request, $id)
    {
        $ad = Ad::findOrFail($id);

        $validated = $request->validate([
            'boost_type' => 'required|in:boost_3,boost_7,boost_15,boost_30',
        ]);

        $durations = ['boost_3' => 3, 'boost_7' => 7, 'boost_15' => 15, 'boost_30' => 30];
        $days = $durations[$validated['boost_type']];

        $boostEnd = now()->addDays($days);
        if ($ad->isCurrentlyBoosted() && $ad->boost_end) {
            $boostEnd = $ad->boost_end->addDays($days);
        }

        // Octroi gratuit : jamais présenté comme payé (AdDisclosure).
        $ad->update([
            'is_boosted' => true,
            'boost_end' => $boostEnd,
            'boost_type' => $validated['boost_type'],
            'boost_source' => 'admin',
        ]);

        return back()->with('success', "Boost activé pour « {$ad->title} » jusqu'au {$boostEnd->format('d/m/Y à H:i')}.");
    }

    /**
     * Activer/étendre le mode urgent manuellement (admin)
     */
    public function grantUrgent(Request $request, $id)
    {
        $ad = Ad::findOrFail($id);

        $validated = $request->validate([
            'duration_days' => 'required|integer|min:1|max:90',
        ]);

        // Un formulaire envoie du texte (« 30 ») : Carbon exige un nombre.
        $durationDays = (int) $validated['duration_days'];
        $urgentUntil = now()->addDays($durationDays);
        if ($ad->isCurrentlyUrgent() && $ad->urgent_until) {
            $urgentUntil = $ad->urgent_until->addDays($durationDays);
        }

        // Octroi gratuit : jamais présenté comme payé (AdDisclosure).
        $ad->update([
            'is_urgent' => true,
            'urgent_until' => $urgentUntil,
            'urgent_source' => 'admin',
            'sidebar_priority' => 1,
        ]);

        return back()->with('success', "Mode Urgent activé pour « {$ad->title} » jusqu'au {$urgentUntil->format('d/m/Y à H:i')}.");
    }

    /**
     * Désactiver un boost (admin)
     */
    public function revokeBoost($id)
    {
        $ad = Ad::findOrFail($id);
        $ad->update([
            'is_boosted' => false,
            'boost_end' => null,
            'boost_type' => null,
            'boost_source' => null,
        ]);

        return back()->with('success', "Boost désactivé pour « {$ad->title} ».");
    }

    /**
     * Désactiver le mode urgent (admin)
     */
    public function revokeUrgent($id)
    {
        $ad = Ad::findOrFail($id);
        $ad->update([
            'is_urgent' => false,
            'urgent_until' => null,
            'urgent_source' => null,
            'sidebar_priority' => 0,
        ]);

        return back()->with('success', "Mode Urgent désactivé pour « {$ad->title} ».");
    }

    // Logs des comptes supprimés
    public function deletedAccounts()
    {
        $deletedUsers = User::onlyTrashed()->latest('deleted_at')->paginate(20);

        // Récupérer les logs détaillés de suppression (email original, motif, etc.)
        $deletionLogs = DB::table('deleted_accounts')
            ->get()
            ->keyBy('user_id');

        $originalEmails = $deletedUsers->getCollection()
            ->map(function (User $user) use ($deletionLogs) {
                $log = $deletionLogs->get($user->id);

                return BlockedEmail::normalize((string) ($log->email ?? $user->email));
            })
            ->filter()
            ->unique()
            ->values();

        $blockedEmails = BlockedEmail::query()
            ->whereIn('email', $originalEmails)
            ->get()
            ->keyBy('email');

        $documentOwners = \App\Services\ProfessionalArchive::owners($deletedUsers->getCollection()->modelKeys());

        return view('admin.deleted-accounts', compact('deletedUsers', 'deletionLogs', 'blockedEmails', 'documentOwners'));
    }

    // Restaurer un compte supprimé
    public function restoreAccount($id)
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $deletionLog = DB::table('deleted_accounts')->where('user_id', $user->id)->first();
        $originalEmail = BlockedEmail::normalize((string) ($deletionLog->email ?? $user->email));

        if (str_ends_with($user->email, '@deleted.local') && filter_var($originalEmail, FILTER_VALIDATE_EMAIL)) {
            $emailAlreadyUsed = User::withTrashed()
                ->where('email', $originalEmail)
                ->whereKeyNot($user->id)
                ->exists();

            if ($emailAlreadyUsed) {
                return back()->with('error', 'Ce compte ne peut pas être restauré : son adresse e-mail originale est déjà utilisée par un autre compte.');
            }

            $user->email = $originalEmail;
            $user->save();
        }

        $user->restore();

        BlockedEmail::query()
            ->where('email', $originalEmail)
            ->orWhere('source_user_id', $user->id)
            ->delete();

        return back()->with('success', 'Compte de '.$user->name.' restauré avec succès');
    }

    // Supprimer définitivement un compte
    public function forceDeleteAccount($id)
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $userName = $user->name;

        if ($user->hasKeptServiceOrders()) {
            return back()->with('error', 'Le compte de '.$userName.' porte des commandes à conserver : il ne peut pas être supprimé définitivement.');
        }

        if (\App\Services\ProfessionalArchive::hasDocuments($user) && ! request()->boolean('confirm_archive_loss')) {
            return back()->with('error', 'Ce compte contient des documents professionnels. Vérifiez la conservation des pièces avant toute purge.');
        }

        $user->forceDelete();

        return back()->with('success', 'Compte de '.$userName.' supprimé définitivement');
    }

    // ===== GESTION DES ABONNEMENTS =====

    // Liste des abonnements
    public function subscriptions(Request $request)
    {
        $query = User::query();

        // Filtrer par plan
        if ($request->filled('plan')) {
            $query->where('plan', $request->plan);
        }

        // Filtrer par statut abonnement
        if ($request->filled('subscription_status')) {
            if ($request->subscription_status === 'active') {
                $query->where('subscription_end', '>', now());
            } elseif ($request->subscription_status === 'expired') {
                $query->where('subscription_end', '<=', now())
                    ->whereNotNull('subscription_end');
            } elseif ($request->subscription_status === 'none') {
                $query->whereNull('subscription_end');
            }
        }

        // Recherche
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $users = $query->orderByDesc('subscription_end')->paginate(20);

        // Statistiques
        $stats = [
            'total_premium' => User::where('plan', '!=', 'FREE')->count(),
            'active_subscriptions' => User::where('subscription_end', '>', now())->count(),
            'expired_subscriptions' => User::where('subscription_end', '<=', now())
                ->whereNotNull('subscription_end')->count(),
            'starter_count' => User::where('plan', 'STARTER')->count(),
            'pro_count' => User::where('plan', 'PRO')->count(),
            'business_count' => User::where('plan', 'BUSINESS')->count(),
        ];

        $plans = config('admin.plans');

        $providerSubscriptionPlans = ProviderSubscriptionPlans::all();
        $proSubscriptionReadiness = PlatformFeatures::proSubscriptionReadiness();
        // Abonnements Premium : filtre par état et recherche par membre.
        $providerState = (string) $request->query('provider_state', '');
        $providerQuery = ProSubscription::with('user');
        match ($providerState) {
            'late' => $providerQuery->paymentLate()->orderBy('grace_ends_at'),
            'active' => $providerQuery->currentlyActive(),
            'pending' => $providerQuery->where('status', 'pending'),
            'ending' => $providerQuery->currentlyActive()->where('auto_renew', false),
            'stripe' => $providerQuery->whereNotNull('stripe_subscription_id'),
            'ended' => $providerQuery->whereIn('status', ['cancelled', 'expired']),
            default => $providerState = '',
        };
        $providerSearch = trim((string) $request->query('provider_search', ''));
        if ($providerSearch !== '') {
            $providerQuery->whereHas('user', function ($q) use ($providerSearch) {
                $q->where('name', 'like', '%'.$providerSearch.'%')
                    ->orWhere('email', 'like', '%'.$providerSearch.'%');
            });
        }
        $providerSubscriptions = $providerQuery
            ->latest()
            ->paginate(12, ['*'], 'provider_page')
            ->withQueryString();
        $providerStats = [
            'total' => ProSubscription::count(),
            'late' => ProSubscription::paymentLate()->count(),
            'active' => ProSubscription::currentlyActive()->count(),
            'pending' => ProSubscription::where('status', 'pending')->count(),
            'ending' => ProSubscription::currentlyActive()->where('auto_renew', false)->count(),
            'stripe' => ProSubscription::whereNotNull('stripe_subscription_id')->count(),
        ];

        return view('admin.subscriptions.index', compact(
            'users',
            'stats',
            'plans',
            'providerSubscriptionPlans',
            'proSubscriptionReadiness',
            'providerSubscriptions',
            'providerStats',
            'providerState',
            'providerSearch'
        ));
    }

    public function updateProviderSubscriptionPlans(Request $request)
    {
        // Une formule à prélèvement se règle en entier. Un accès à paiement unique
        // n'expose que sa mise en vente, son prix et sa description : sa durée et sa
        // nature viennent de la configuration.
        $rules = ['plans' => 'required|array'];
        foreach (array_keys(ProviderSubscriptionPlans::catalog()) as $key) {
            $field = 'plans.'.$key;
            $rules += [
                $field => 'sometimes|array',
                $field.'.enabled' => 'nullable|boolean',
                $field.'.amount' => 'required_with:'.$field.'|numeric|min:'.ProviderSubscriptionPlans::MINIMUM_AMOUNT.'|max:9999',
                $field.'.description' => 'nullable|string|max:255',
            ];
            if (! ProviderSubscriptionPlans::isOneTime($key)) {
                $rules += [
                    $field.'.recommended' => 'nullable|boolean',
                    $field.'.label' => 'required_with:'.$field.'|string|max:80',
                    $field.'.price' => 'required_with:'.$field.'|string|max:40',
                    $field.'.period' => 'required_with:'.$field.'|string|max:40',
                    $field.'.original_price' => 'nullable|string|max:40',
                    $field.'.badge' => 'nullable|string|max:80',
                    $field.'.subtitle' => 'nullable|string|max:120',
                    $field.'.features' => 'required_with:'.$field.'|string',
                ];
            }
        }
        $validated = $request->validate($rules);

        ProviderSubscriptionPlans::saveFromAdminInput($validated['plans']);

        return back()->with('success', 'Cartes d’abonnement prestataire mises à jour.');
    }

    public function grantProviderSubscription(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'plan' => ['required', 'in:monthly'],
            'duration' => ['required', 'integer', 'min:1', 'max:730'],
        ]);
        $user = User::where('email', $validated['email'])->firstOrFail();
        if (! $user->isServiceProvider()) {
            return back()->with('error', 'Cet utilisateur doit d’abord activer un profil prestataire.');
        }

        if ($user->hasActiveProSubscription()) {
            return back()->with('error', 'Cet utilisateur possède déjà un abonnement Pro actif.');
        }

        $subscription = ProSubscription::create([
            'user_id' => $user->id,
            'plan' => $validated['plan'],
            'amount' => 0,
            'status' => 'active',
            'starts_at' => now(),
            // Un formulaire envoie du texte (« 30 ») : Carbon exige un nombre.
            'ends_at' => now()->addDays((int) $validated['duration']),
            'auto_renew' => false,
            'notifications_enabled' => true,
            'realtime_notifications' => $user->pro_notifications_realtime ?? true,
            'selected_categories' => $user->pro_service_categories ?? [],
            'intervention_radius' => $user->pro_intervention_radius ?? 30,
        ]);

        $user->update([
            'pro_subscription_plan' => $subscription->plan,
            'pro_status' => 'active',
        ]);

        AccountStatusNotification::dispatch($user, 'premium_granted', ['until' => $subscription->ends_at->format('d/m/Y')]);

        return back()->with('success', 'Accès Pro manuel accordé à '.$user->name.'. Aucun prélèvement Stripe ne sera créé.');
    }

    public function suspendProviderSubscription(ProSubscription $proSubscription)
    {
        try {
            $this->providerSubscriptionService->suspend($proSubscription);
            AccountStatusNotification::dispatch($proSubscription->user, 'premium_suspended');

            return back()->with('success', 'Abonnement prestataire suspendu.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function resumeProviderSubscription(ProSubscription $proSubscription)
    {
        try {
            $resumed = $this->providerSubscriptionService->resumeSuspended($proSubscription);
            AccountStatusNotification::dispatch($proSubscription->user, 'premium_resumed', [
                'until' => optional($resumed->ends_at)->format('d/m/Y'),
            ]);

            return back()->with('success', 'Abonnement prestataire réactivé.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function cancelProviderSubscription(ProSubscription $proSubscription)
    {
        try {
            $this->providerSubscriptionService->cancelImmediately($proSubscription);
            AccountStatusNotification::dispatch($proSubscription->user, 'premium_cancelled');

            return back()->with('success', 'Abonnement prestataire annulé immédiatement.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function endProviderSubscriptionAtPeriodEnd(ProSubscription $proSubscription)
    {
        if ($proSubscription->isPaymentLate()) {
            return back()->with('error', 'Un paiement est en retard sur cet abonnement : prolongez le délai ou annulez-le immédiatement.');
        }

        try {
            $ending = $this->providerSubscriptionService->cancelAtPeriodEnd($proSubscription);
            AccountStatusNotification::dispatch($proSubscription->user, 'premium_end_scheduled', [
                'until' => optional($ending->ends_at)->format('d/m/Y'),
            ]);

            return back()->with('success', 'L’abonnement s’arrêtera à la fin de la période payée, sans nouveau prélèvement.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function resumeProviderSubscriptionRenewal(ProSubscription $proSubscription)
    {
        try {
            $resumed = $this->providerSubscriptionService->resumeRenewal($proSubscription);
            AccountStatusNotification::dispatch($proSubscription->user, 'premium_renewal_resumed', [
                'until' => optional($resumed->ends_at)->format('d/m/Y'),
            ]);

            return back()->with('success', 'Le renouvellement automatique est rétabli.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function extendProviderSubscriptionGrace(Request $request, ProSubscription $proSubscription)
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:'.ProviderSubscriptionService::MAX_GRACE_EXTENSION_DAYS],
        ]);

        try {
            $extended = $this->providerSubscriptionService->extendPaymentGrace($proSubscription, (int) $validated['days']);
            if (! $extended->isPaymentLate()) {
                return back()->with('success', 'Stripe indique que le paiement a été régularisé entre-temps : plus aucun délai n’est nécessaire.');
            }
            AccountStatusNotification::dispatch($proSubscription->user, 'payment_grace_extended', [
                'until' => $extended->grace_ends_at->format('d/m/Y'),
            ]);

            return back()->with('success', 'Délai prolongé jusqu’au '.$extended->grace_ends_at->format('d/m/Y').'. Le membre est prévenu.');
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function retryProviderSubscriptionPayment(ProSubscription $proSubscription)
    {
        if (! $proSubscription->isPaymentLate()) {
            return back()->with('error', 'Cet abonnement n’a aucun paiement en retard.');
        }

        try {
            return match ($this->providerSubscriptionService->retryLatePayment($proSubscription)) {
                'paid' => back()->with('success', 'Paiement accepté : l’abonnement est à jour. Le membre est prévenu.'),
                'settled' => back()->with('success', 'Stripe ne voit plus de retard sur cet abonnement : son état a été mis à jour.'),
                'processing' => back()->with('success', 'Prélèvement lancé. Sa confirmation par la banque prend quelques jours.'),
                'refused' => back()->with('error', 'Le moyen de paiement du membre a de nouveau été refusé. Le délai en cours n’est pas modifié.'),
                default => back()->with('error', 'Stripe n’a pas pu présenter la facture (aucune facture ouverte, ou paiement déjà en cours).'),
            };
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    // Modifier l'abonnement d'un utilisateur
    public function updateSubscription(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'plan' => 'required|in:FREE,STARTER,PRO,BUSINESS',
            'subscription_end' => 'nullable|date',
        ]);

        $user->plan = $validated['plan'];

        if ($validated['plan'] === 'FREE') {
            $user->subscription_end = null;
        } elseif ($request->filled('subscription_end')) {
            $user->subscription_end = $validated['subscription_end'];
        }

        $user->save();

        return back()->with('success', 'Abonnement de '.$user->name.' mis à jour avec succès');
    }

    // Suspendre un abonnement
    public function suspendSubscription($id)
    {
        $user = User::findOrFail($id);
        $user->subscription_end = now()->subDay();
        $user->save();

        return back()->with('success', 'Abonnement de '.$user->name.' suspendu');
    }

    // Annuler un abonnement (retour à FREE)
    public function cancelSubscription($id)
    {
        $user = User::findOrFail($id);
        $user->plan = 'FREE';
        $user->subscription_end = null;
        $user->save();

        return back()->with('success', 'Abonnement de '.$user->name.' annulé');
    }

    // ===== STATISTIQUES =====

    public function stats()
    {
        // Statistiques générales
        $generalStats = [
            'total_users' => User::count(),
            'total_ads' => Ad::count(),
            'active_ads' => Ad::where('status', 'active')->count(),
            'verified_users' => User::withVerifiedProfileBadge()->count(),
            // Premium réel : abonnement ou accès à paiement unique en cours (pas l'ancienne colonne users.plan).
            'premium_users' => ProSubscription::currentlyActive()->distinct()->count('user_id'),
        ];

        // Inscriptions par jour (30 derniers jours)
        $registrationsByDay = User::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as count')
        )
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Annonces par jour (30 derniers jours)
        $adsByDay = Ad::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as count')
        )
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Répartition par catégorie
        $adsByCategory = Ad::select('category', DB::raw('COUNT(*) as count'))
            ->groupBy('category')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // Répartition Premium : membres sans Premium, puis Premium en cours par formule.
        $usersByPlan = $this->premiumBreakdown($generalStats['total_users'], $generalStats['premium_users']);

        // Répartition par type d'utilisateur
        $usersByType = User::select('user_type', DB::raw('COUNT(*) as count'))
            ->groupBy('user_type')
            ->get();

        $canViewUsers = request()->user()->hasAdminPrivilege('manage_users');
        $topUsers = $allUsers = collect();
        if ($canViewUsers) {
            // Top utilisateurs par annonces
            $topUsers = User::withCount('ads')
                ->orderByDesc('ads_count')
                ->limit(10)
                ->get();

            // Recensement complet des utilisateurs avec niveau de configuration
            $allUsers = User::withCount('ads')
                ->orderByDesc('created_at')
                ->get()
                ->map(function ($user) {
                    // Calcul du niveau de complétion du profil
                    $fields = [
                        'name' => ! empty($user->name),
                        'email' => ! empty($user->email),
                        'phone' => ! empty($user->phone),
                        'avatar' => ! empty($user->avatar),
                        'city' => ! empty($user->city),
                        'country' => ! empty($user->country),
                        'address' => ! empty($user->address),
                        'bio' => ! empty($user->bio),
                    ];

                    if ($user->isProfessionnel()) {
                        $fields['profession'] = ! empty($user->profession);
                        $fields['business_type'] = ! empty($user->business_type);
                        $fields['company_name'] = ! empty($user->company_name);
                    }

                    $filled = count(array_filter($fields));
                    $total = count($fields);
                    $user->profile_completion = $total > 0 ? round(($filled / $total) * 100) : 0;
                    $user->profile_filled = $filled;
                    $user->profile_total = $total;

                    return $user;
                });
        }

        return view('admin.stats', compact(
            'generalStats',
            'registrationsByDay',
            'adsByDay',
            'adsByCategory',
            'usersByPlan',
            'usersByType',
            'canViewUsers',
            'topUsers',
            'allUsers'
        ));
    }

    /**
     * Membres sans Premium et Premium en cours par formule (mensuel, 3 mois, 6 mois, accès offert).
     *
     * @return array<int, array{plan: string, count: int}>
     */
    private function premiumBreakdown(int $totalUsers, int $premiumUsers): array
    {
        $rows = [['plan' => 'Sans Premium', 'count' => max(0, $totalUsers - $premiumUsers)]];

        $byPlan = ProSubscription::currentlyActive()
            ->select('plan', DB::raw('COUNT(DISTINCT user_id) as count'))
            ->groupBy('plan')
            ->orderBy('plan')
            ->get();

        foreach ($byPlan as $row) {
            $label = ProviderSubscriptionPlans::get((string) $row->plan)['label'] ?? (string) $row->plan;
            $rows[] = ['plan' => 'Premium '.$label, 'count' => (int) $row->count];
        }

        return $rows;
    }

    // ===== PARAMÈTRES =====

    public function settings()
    {
        $settings = [
            'general' => Setting::getGroup('general'),
            'ads' => Setting::getGroup('ads'),
            'points' => Setting::getGroup('points'),
            'email' => Setting::getGroup('email'),
            'security' => Setting::getGroup('security'),
        ];

        $mailSummary = $this->buildMailConfigSummary();
        $categoryDefinitions = MarketplaceCategoryRegistry::definitions();
        $categoryStates = MarketplaceCategoryRegistry::states();
        $proSubscriptionReadiness = PlatformFeatures::proSubscriptionReadiness();
        $legalSettings = [
            'legal_entity_name' => PlatformFeatures::legalValue('legal_entity_name', 'entity_name'),
            'legal_entity_form' => PlatformFeatures::legalValue('legal_entity_form', 'entity_form'),
            'legal_registration_number' => PlatformFeatures::legalValue('legal_registration_number', 'registration_number'),
            'legal_siret' => PlatformFeatures::legalValue('legal_siret', 'siret'),
            'legal_share_capital' => PlatformFeatures::legalValue('legal_share_capital', 'share_capital'),
            'legal_registration_date' => PlatformFeatures::legalValue('legal_registration_date', 'registration_date'),
            'legal_ape_code' => PlatformFeatures::legalValue('legal_ape_code', 'ape_code'),
            'legal_vat_number' => PlatformFeatures::legalValue('legal_vat_number', 'vat_number'),
            'legal_address' => PlatformFeatures::legalValue('legal_address', 'address'),
            'legal_publication_director' => PlatformFeatures::legalValue('legal_publication_director', 'publication_director'),
            'platform_public_url' => Setting::get('platform_public_url', config('app.url')),
            'stripe_billing_portal_configured' => Setting::get('stripe_billing_portal_configured', '0'),
        ];

        return view('admin.settings', compact(
            'settings',
            'mailSummary',
            'categoryDefinitions',
            'categoryStates',
            'proSubscriptionReadiness',
            'legalSettings'
        ));
    }

    public function updateSettingsGeneral(Request $request)
    {
        $validated = $request->validate([
            'contact_email' => 'required|email|max:255',
        ]);

        Setting::set('contact_email', $validated['contact_email'], 'general');

        return back()->with('success', 'Paramètres généraux mis à jour avec succès');
    }


    public function updateSettingsCatalog(Request $request)
    {
        $allowedIds = array_keys(MarketplaceCategoryRegistry::definitions());
        $validated = $request->validate([
            'enabled_categories' => ['nullable', 'array'],
            'enabled_categories.*' => ['string', \Illuminate\Validation\Rule::in($allowedIds)],
        ]);

        MarketplaceCategoryRegistry::storeEnabledIds($validated['enabled_categories'] ?? []);

        return back()->with('success', 'Disponibilité des activités mise à jour. Les annonces historiques ont été conservées.');
    }

    public function updateSettingsLegal(Request $request)
    {
        $validated = $request->validate([
            'legal_entity_name' => ['nullable', 'string', 'max:255'],
            'legal_entity_form' => ['nullable', 'string', 'max:100'],
            'legal_registration_number' => ['nullable', 'string', 'max:100'],
            'legal_siret' => ['nullable', 'string', 'regex:/^\\d{3} ?\\d{3} ?\\d{3} ?\\d{5}$/'],
            'legal_share_capital' => ['nullable', 'string', 'max:100'],
            'legal_registration_date' => ['nullable', 'date_format:d/m/Y'],
            'legal_ape_code' => ['nullable', 'string', 'max:100'],
            'legal_vat_number' => ['nullable', 'string', 'max:100'],
            'legal_address' => ['nullable', 'string', 'max:500'],
            'legal_publication_director' => ['nullable', 'string', 'max:255'],
            'platform_public_url' => ['nullable', 'url:https', 'max:255'],
        ]);

        foreach ($validated as $key => $value) {
            Setting::set($key, trim((string) $value), 'legal');
        }
        Setting::set('stripe_billing_portal_configured', $request->boolean('stripe_billing_portal_configured') ? '1' : '0', 'subscriptions');

        return back()->with('success', 'Identité légale et URL publique mises à jour.');
    }

    public function updateSettingsProSubscriptions(Request $request)
    {
        try {
            PlatformFeatures::setProSubscriptionsEnabled($request->boolean('enabled'));
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            $request->boolean('enabled')
                ? 'Les abonnements Pro sont maintenant ouverts à la souscription.'
                : 'Les nouvelles souscriptions Pro ont été désactivées. Les abonnements existants restent suivis.'
        );
    }

    public function updateSettingsPoints(Request $request)
    {
        abort(410, \App\Support\RetiredPoints::MESSAGE);
    }

    public function updateSettingsEmail(Request $request)
    {
        $validated = $request->validate([
            'mail_driver' => 'required|in:failover,brevo,brevo_secondary,smtp,mailgun,ses,log',
            'mail_from_address' => 'required|email|max:255',
            'mail_from_name' => 'required|string|max:255',
            'mail_reply_to_address' => 'nullable|email|max:255',
            'mail_reply_to_name' => 'nullable|string|max:255',
            'mail_admin_address' => 'required|email|max:255',
            'mail_admin_copy_address' => 'nullable|email|max:255',
        ]);

        $replyToAddress = trim((string) ($validated['mail_reply_to_address'] ?? ''));
        if ($replyToAddress === '') {
            $replyToAddress = $validated['mail_admin_address'];
        }

        $replyToName = trim((string) ($validated['mail_reply_to_name'] ?? ''));
        if ($replyToName === '') {
            $replyToName = $validated['mail_from_name'];
        }

        Setting::set('mail_driver', $validated['mail_driver'], 'email');
        Setting::set('mail_from_address', $validated['mail_from_address'], 'email');
        Setting::set('mail_from_name', $validated['mail_from_name'], 'email');
        Setting::set('mail_reply_to_address', $replyToAddress, 'email');
        Setting::set('mail_reply_to_name', $replyToName, 'email');
        Setting::set('mail_admin_address', $validated['mail_admin_address'], 'email');
        // Copie des alertes de contact vers une seconde adresse (vide = pas de copie).
        Setting::set('mail_admin_copy_address', trim((string) ($validated['mail_admin_copy_address'] ?? '')), 'email');
        Setting::set('email_new_message', $request->has('email_new_message') ? '1' : '0', 'email');

        return back()->with('success', 'Paramètres email mis à jour avec succès');
    }

    public function sendTestEmail(Request $request)
    {
        $validated = $request->validate([
            'test_email' => 'nullable|email|max:255',
        ]);

        $targetEmail = $validated['test_email']
            ?? Setting::get('mail_admin_address', config('mail.admin_email'))
            ?? config('mail.from.address');

        try {
            Mail::to($targetEmail)->send(new AdminTestMail([
                'mailer' => config('mail.default'),
                'from_address' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
                'reply_to_address' => config('mail.reply_to.address'),
                'reply_to_name' => config('mail.reply_to.name'),
                'admin_email' => config('mail.admin_email'),
                'environment' => app()->environment(),
                'sent_at' => now()->format('d/m/Y H:i:s'),
            ]));

            return back()->with('success', "Email de test envoyé à {$targetEmail}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Échec de l\'envoi du mail de test : '.$e->getMessage());
        }
    }

    public function updateSettingsSecurity(Request $request)
    {
        Setting::set('email_verification_enabled', $request->has('email_verification_enabled') ? '1' : '0', 'security');

        return back()->with('success', 'Paramètres de sécurité mis à jour avec succès');
    }

    public function updateSettingsSystem(Request $request)
    {
        $action = $request->input('action');

        if ($action === 'clear_cache') {
            Artisan::call('cache:clear');
            Artisan::call('config:clear');
            Artisan::call('view:clear');

            return back()->with('success', 'Cache vidé avec succès');
        }

        if ($action === 'optimize') {
            Artisan::call('optimize');

            return back()->with('success', 'Application optimisée avec succès');
        }

        return back()->with('error', 'Action non reconnue');
    }

    protected function buildMailConfigSummary(): array
    {
        $contactEmail = Setting::get('contact_email', config('mail.admin_email'));
        $driver = Setting::get('mail_driver', config('mail.default'));
        $fromAddress = Setting::get('mail_from_address', config('mail.from.address'));
        $fromName = Setting::get('mail_from_name', config('mail.from.name'));
        $adminEmail = Setting::get('mail_admin_address', $contactEmail ?: config('mail.admin_email'));
        $storedReplyToAddress = Setting::get('mail_reply_to_address', config('mail.reply_to.address'));
        $storedReplyToName = Setting::get('mail_reply_to_name', config('mail.reply_to.name'));
        $replyToAddress = $storedReplyToAddress ?: $adminEmail;
        $replyToName = $storedReplyToName ?: $fromName;

        $missingFields = [];
        foreach ([
            'contact_email' => $contactEmail,
            'mail_from_address' => $fromAddress,
            'mail_from_name' => $fromName,
            'mail_admin_address' => $adminEmail,
            'mail_reply_to_address' => $replyToAddress,
        ] as $field => $value) {
            if (! is_string($value) || trim($value) === '') {
                $missingFields[] = $field;
            }
        }

        return [
            'driver' => $driver,
            'contact_email' => $contactEmail,
            'from_address' => $fromAddress,
            'from_name' => $fromName,
            'reply_to_address' => $replyToAddress,
            'reply_to_name' => $replyToName,
            'admin_email' => $adminEmail,
            'reply_to_uses_admin_fallback' => $storedReplyToAddress !== $replyToAddress,
            'is_complete' => count($missingFields) === 0,
            'missing_fields' => $missingFields,
        ];
    }

    // ===== GESTION DES ADMINS =====

    // Liste des administrateurs (réservé à l'admin principal)
    public function admins()
    {
        // Vérifier si c'est l'admin principal
        if (! $this->isPrincipalAdmin()) {
            abort(403, 'Accès réservé à l\'administrateur principal');
        }

        $admins = User::where('role', 'admin')->get();
        $privileges = config('admin.privileges');

        return view('admin.admins.index', compact('admins', 'privileges'));
    }

    // Promouvoir un utilisateur en admin
    public function promoteToAdmin(Request $request, $id)
    {
        if (! $this->isPrincipalAdmin()) {
            abort(403, 'Accès réservé à l\'administrateur principal');
        }

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'privileges' => 'nullable|array',
            'privileges.*' => 'in:'.implode(',', array_keys(config('admin.privileges'))),
        ]);

        $user->role = 'admin';
        $user->admin_privileges = array_values($validated['privileges'] ?? []);
        $user->save();

        AccountStatusNotification::dispatch($user, 'admin_promoted', ['privileges' => $user->adminPrivilegeList()]);

        return back()->with('success', $user->name.' a été promu administrateur');
    }

    // Révoquer les droits admin
    public function revokeAdmin($id)
    {
        if (! $this->isPrincipalAdmin()) {
            abort(403, 'Accès réservé à l\'administrateur principal');
        }

        $user = User::findOrFail($id);

        // Vérifier que ce n'est pas l'admin principal
        if ($user->email === config('admin.principal_admin.email')) {
            return back()->with('error', 'Impossible de révoquer l\'administrateur principal');
        }

        $wasAdmin = $user->role === 'admin';
        $user->role = 'user';
        $user->admin_privileges = null;
        $user->save();

        if ($wasAdmin) {
            AccountStatusNotification::dispatch($user, 'admin_revoked');
        }

        return back()->with('success', 'Droits administrateur de '.$user->name.' révoqués');
    }

    // Mettre à jour les privilèges d'un admin
    public function updateAdminPrivileges(Request $request, $id)
    {
        if (! $this->isPrincipalAdmin()) {
            abort(403, 'Accès réservé à l\'administrateur principal');
        }

        $user = User::findOrFail($id);

        // Vérifier que ce n'est pas l'admin principal
        if ($user->email === config('admin.principal_admin.email')) {
            return back()->with('error', 'Impossible de modifier les privilèges de l\'administrateur principal');
        }

        $validated = $request->validate([
            'privileges' => 'nullable|array',
            'privileges.*' => 'in:'.implode(',', array_keys(config('admin.privileges'))),
        ]);

        abort_unless($user->isAdmin(), 422);
        $previousPrivileges = $user->adminPrivilegeList();
        $user->admin_privileges = array_values($validated['privileges'] ?? []);
        $user->save();

        // Pas de notification si rien n'a réellement changé.
        $newPrivileges = $user->adminPrivilegeList();
        if (array_diff($previousPrivileges, $newPrivileges) !== [] || array_diff($newPrivileges, $previousPrivileges) !== []) {
            AccountStatusNotification::dispatch($user, 'admin_privileges_updated', ['privileges' => $newPrivileges]);
        }

        return back()->with('success', 'Privilèges de '.$user->name.' mis à jour');
    }

    // ===== GESTION DES PUBLICITES =====

    /**
     * Liste des publicités
     */
    public function advertisements()
    {
        $advertisements = Advertisement::orderBy('priority', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('admin.advertisements.index', compact('advertisements'));
    }

    /**
     * Formulaire de création d'une publicité
     */
    public function createAdvertisement()
    {
        return view('admin.advertisements.create');
    }

    /**
     * Enregistrer une nouvelle publicité
     */
    public function storeAdvertisement(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'link' => 'nullable|url|max:500',
            'position' => 'required|in:sidebar,banner,popup',
            'priority' => 'required|integer|min:0|max:100',
            'is_active' => 'nullable',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $advertisement = new Advertisement;
        $advertisement->title = $validated['title'];
        $advertisement->description = $validated['description'] ?? null;
        $advertisement->link = $validated['link'] ?? null;
        $advertisement->position = $validated['position'];
        $advertisement->priority = $validated['priority'];
        $advertisement->is_active = $request->has('is_active');
        $advertisement->starts_at = $validated['starts_at'] ?? null;
        $advertisement->ends_at = $validated['ends_at'] ?? null;

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('advertisements', config('filesystems.default', 'public'));
            $advertisement->image = $path;
        }

        $advertisement->save();

        return redirect()->route('admin.advertisements')->with('success', 'Publicité créée avec succès');
    }

    /**
     * Formulaire d'édition d'une publicité
     */
    public function editAdvertisement($id)
    {
        $advertisement = Advertisement::findOrFail($id);

        return view('admin.advertisements.edit', compact('advertisement'));
    }

    /**
     * Mettre à jour une publicité
     */
    public function updateAdvertisement(Request $request, $id)
    {
        $advertisement = Advertisement::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'link' => 'nullable|url|max:500',
            'position' => 'required|in:sidebar,banner,popup',
            'priority' => 'required|integer|min:0|max:100',
            'is_active' => 'nullable',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $advertisement->title = $validated['title'];
        $advertisement->description = $validated['description'] ?? null;
        $advertisement->link = $validated['link'] ?? null;
        $advertisement->position = $validated['position'];
        $advertisement->priority = $validated['priority'];
        $advertisement->is_active = $request->has('is_active');
        $advertisement->starts_at = $validated['starts_at'] ?? null;
        $advertisement->ends_at = $validated['ends_at'] ?? null;

        if ($request->hasFile('image')) {
            // Supprimer l'ancienne image
            if ($advertisement->image) {
                \Storage::disk(config('filesystems.default', 'public'))->delete($advertisement->image);
            }
            $path = $request->file('image')->store('advertisements', config('filesystems.default', 'public'));
            $advertisement->image = $path;
        }

        $advertisement->save();

        return redirect()->route('admin.advertisements')->with('success', 'Publicité mise à jour avec succès');
    }

    /**
     * Supprimer une publicité
     */
    public function deleteAdvertisement($id)
    {
        $advertisement = Advertisement::findOrFail($id);

        if ($advertisement->image) {
            \Storage::disk(config('filesystems.default', 'public'))->delete($advertisement->image);
        }

        $advertisement->delete();

        return back()->with('success', 'Publicité supprimée avec succès');
    }

    /**
     * Activer/Désactiver une publicité
     */
    public function toggleAdvertisement($id)
    {
        $advertisement = Advertisement::findOrFail($id);
        $advertisement->is_active = ! $advertisement->is_active;
        $advertisement->save();

        $status = $advertisement->is_active ? 'activée' : 'désactivée';

        return back()->with('success', 'Publicité '.$status.' avec succès');
    }

    // ===== GESTION DES VÉRIFICATIONS =====

    /**
     * Liste des vérifications de profil
     */
    public function verifications(Request $request)
    {
        $query = IdentityVerification::with('user', 'reviewer');

        // Filtrer par statut
        if ($request->filled('status')) {
            if ($request->status === 'resubmitted') {
                $query->where('status', 'pending')->where('resubmission_count', '>', 0);
            } else {
                $query->where('status', $request->status);
            }
        } else {
            // Par défaut, montrer uniquement les demandes payées à traiter.
            $query->whereIn('status', ['pending', 'returned'])
                ->where('payment_status', 'paid');
        }

        // Filtrer par statut de paiement
        if ($request->filled('payment')) {
            $query->where('payment_status', $request->payment);
        }

        // Filtrer par type
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Recherche par nom/email utilisateur
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $verifications = $query->latest('submitted_at')->paginate(15);

        $stats = [
            'pending' => IdentityVerification::where('status', 'pending')->where('payment_status', 'paid')->count(),
            'pending_paid' => IdentityVerification::where('status', 'pending')->where('payment_status', 'paid')->count(),
            'pending_unpaid' => IdentityVerification::whereIn('status', ['awaiting_payment', 'pending'])->where('payment_status', '!=', 'paid')->count(),
            'returned' => IdentityVerification::where('status', 'returned')->count(),
            'resubmitted' => IdentityVerification::where('status', 'pending')->where('resubmission_count', '>', 0)->count(),
            'approved' => IdentityVerification::where('status', 'approved')->count(),
            'rejected' => IdentityVerification::where('status', 'rejected')->count(),
            'total' => IdentityVerification::count(),
            'to_process' => IdentityVerification::whereIn('status', ['pending', 'returned'])->where('payment_status', 'paid')->count(),
        ];

        return view('admin.verifications.index', compact('verifications', 'stats'));
    }

    /**
     * Détail d'une vérification
     */
    public function showVerification($id)
    {
        $verification = IdentityVerification::with('user', 'reviewer')->findOrFail($id);

        return view('admin.verifications.show', compact('verification'));
    }

    /**
     * Approuver une vérification (tous les documents validés)
     */
    public function approveVerification($id)
    {
        $verification = IdentityVerification::findOrFail($id);

        if (! $verification->isPending() && ! $verification->isReturned()) {
            return back()->with('error', 'Cette vérification a déjà été traitée.');
        }

        DB::beginTransaction();
        try {
            // Si les documents sont dans le dossier temporaire, les déplacer
            if (str_contains($verification->document_front ?? '', 'verifications-temp/')) {
                $this->moveVerificationDocsToPerma($verification);
            }

            // Marquer tous les documents comme approuvés
            $verification->update([
                'status' => 'approved',
                'document_front_status' => 'approved',
                'document_back_status' => $verification->document_back ? 'approved' : $verification->document_back_status,
                'selfie_status' => $verification->selfie ? 'approved' : $verification->selfie_status,
                'professional_document_status' => $verification->professional_document ? 'approved' : $verification->professional_document_status,
                'reviewed_at' => now(),
                'reviewed_by' => \Auth::id(),
            ]);

            // Mettre à jour le statut de l'utilisateur
            $user = $verification->user;
            $user->update([
                'is_verified' => true,
                'identity_verified' => true,
                'identity_verified_at' => now(),
                'pro_verified' => true,
                'pro_verified_at' => now(),
            ]);

            // Envoyer notification
            \App\Support\SafeNotifier::send($user, new \App\Notifications\VerificationApproved($verification));

            // Décision prise : les pièces ne sont plus nécessaires (politique de confidentialité).
            $verification->refresh()->deleteDocumentsAfterDecision();

            DB::commit();

            return back()->with('success', 'Vérification approuvée avec succès. L\'utilisateur '.$user->name.' est maintenant vérifié.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur approbation vérification: '.$e->getMessage());

            return back()->with('error', 'Erreur lors de l\'approbation: '.$e->getMessage());
        }
    }

    /**
     * Rejeter une vérification (rejet global)
     */
    public function rejectVerification(Request $request, $id)
    {
        $verification = IdentityVerification::findOrFail($id);

        if (! $verification->isPending() && ! $verification->isReturned()) {
            return back()->with('error', 'Cette vérification a déjà été traitée.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $verification->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
            'document_front_status' => 'rejected',
            'document_back_status' => $verification->document_back ? 'rejected' : $verification->document_back_status,
            'selfie_status' => $verification->selfie ? 'rejected' : $verification->selfie_status,
            'professional_document_status' => $verification->professional_document ? 'rejected' : $verification->professional_document_status,
            'reviewed_at' => now(),
            'reviewed_by' => \Auth::id(),
        ]);

        // Réinitialiser les flags de vérification de l'utilisateur
        $user = $verification->user;
        $user->update([
            'is_verified' => false,
            'identity_verified' => false,
            'identity_verified_at' => null,
            'pro_verified' => false,
            'pro_verified_at' => null,
        ]);

        // Notifier l'utilisateur
        $rejectedDocs = $verification->getRejectedDocuments();
        \App\Support\SafeNotifier::send($verification->user, new \App\Notifications\VerificationDocumentRejected(
            $verification, $rejectedDocs, $request->rejection_reason
        ));

        // Refus définitif : une nouvelle demande repart de nouvelles pièces.
        $verification->refresh()->deleteDocumentsAfterDecision();

        return back()->with('success', 'Vérification rejetée. L\'utilisateur a été notifié du motif.');
    }

    /**
     * Revue par document : approuver/rejeter chaque document individuellement
     */
    public function reviewDocuments(Request $request, $id)
    {
        $verification = IdentityVerification::findOrFail($id);

        if (! $verification->isPending() && ! $verification->isReturned()) {
            return back()->with('error', 'Cette vérification a déjà été traitée.');
        }

        $request->validate([
            'document_front_status' => 'required|in:approved,rejected,pending',
            'document_front_rejection_reason' => 'nullable|string|max:500',
            'document_back_status' => 'nullable|in:approved,rejected,pending',
            'document_back_rejection_reason' => 'nullable|string|max:500',
            // Le selfie n'est plus demandé : il n'existe que sur les demandes anciennes.
            'selfie_status' => 'nullable|in:approved,rejected,pending',
            'selfie_rejection_reason' => 'nullable|string|max:500',
            'professional_document_status' => 'nullable|in:approved,rejected,pending',
            'professional_document_rejection_reason' => 'nullable|string|max:500',
            'admin_message' => 'nullable|string|max:1000',
        ]);

        DB::beginTransaction();
        try {
            $updateData = [
                'document_front_status' => $request->document_front_status,
                'document_front_rejection_reason' => $request->document_front_status === 'rejected' ? $request->document_front_rejection_reason : null,
                'admin_message' => $request->admin_message,
                'reviewed_at' => now(),
                'reviewed_by' => \Auth::id(),
            ];

            if ($verification->document_back) {
                $updateData['document_back_status'] = $request->document_back_status ?? 'pending';
                $updateData['document_back_rejection_reason'] = ($request->document_back_status ?? '') === 'rejected' ? $request->document_back_rejection_reason : null;
            }

            if ($verification->professional_document) {
                $updateData['professional_document_status'] = $request->professional_document_status ?? 'pending';
                $updateData['professional_document_rejection_reason'] = ($request->professional_document_status ?? '') === 'rejected' ? $request->professional_document_rejection_reason : null;
            }

            $verification->update($updateData);
            $verification->refresh();

            // Check if all approved → auto-approve the verification
            if ($verification->allDocumentsApproved()) {
                if (str_contains($verification->document_front ?? '', 'verifications-temp/')) {
                    $this->moveVerificationDocsToPerma($verification);
                }

                $verification->update(['status' => 'approved']);

                $user = $verification->user;
                $user->update([
                    'is_verified' => true,
                    'identity_verified' => true,
                    'identity_verified_at' => now(),
                    'pro_verified' => true,
                    'pro_verified_at' => now(),
                ]);

                \App\Support\SafeNotifier::send($user, new \App\Notifications\VerificationApproved($verification));

                $verification->refresh()->deleteDocumentsAfterDecision();

                DB::commit();

                return back()->with('success', 'Tous les documents sont validés. Le profil de '.$user->name.' est maintenant vérifié !');
            }

            // If any document rejected → status returned, notify user
            if ($verification->hasRejectedDocuments()) {
                $verification->update(['status' => 'returned']);
                $rejectedDocs = $verification->getRejectedDocuments();
                \App\Support\SafeNotifier::send($verification->user, new \App\Notifications\VerificationDocumentRejected(
                    $verification, $rejectedDocs, $request->admin_message
                ));

                DB::commit();

                return back()->with('success', 'Documents évalués. Le formulaire a été renvoyé à l\'utilisateur avec les documents rejetés.');
            }

            DB::commit();

            return back()->with('success', 'Statuts des documents mis à jour.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur revue documents: '.$e->getMessage());

            return back()->with('error', 'Erreur lors de la revue: '.$e->getMessage());
        }
    }

    /**
     * Renvoyer le formulaire à l'utilisateur pour corrections
     */
    public function returnVerification(Request $request, $id)
    {
        $verification = IdentityVerification::findOrFail($id);

        if (! $verification->isPending() && ! $verification->isReturned()) {
            return back()->with('error', 'Cette vérification a déjà été traitée.');
        }

        $request->validate([
            'admin_message' => 'required|string|max:1000',
            'document_front_status' => 'nullable|in:approved,rejected,pending',
            'document_back_status' => 'nullable|in:approved,rejected,pending',
            'selfie_status' => 'nullable|in:approved,rejected,pending',
            'professional_document_status' => 'nullable|in:approved,rejected,pending',
        ]);

        $updateData = [
            'status' => 'returned',
            'admin_message' => $request->admin_message,
            'reviewed_at' => now(),
            'reviewed_by' => \Auth::id(),
        ];

        // Document Front : utiliser le statut envoyé depuis la revue, sinon marquer comme rejeté
        $frontStatus = $request->input('document_front_status', $verification->document_front_status);
        if ($frontStatus === 'approved') {
            $updateData['document_front_status'] = 'approved';
            $updateData['document_front_rejection_reason'] = null;
        } else {
            $updateData['document_front_status'] = 'rejected';
            $updateData['document_front_rejection_reason'] = $request->input('document_front_rejection_reason') ?: $request->admin_message;
        }

        // Document Back
        if ($verification->document_back) {
            $backStatus = $request->input('document_back_status', $verification->document_back_status);
            if ($backStatus === 'approved') {
                $updateData['document_back_status'] = 'approved';
                $updateData['document_back_rejection_reason'] = null;
            } else {
                $updateData['document_back_status'] = 'rejected';
                $updateData['document_back_rejection_reason'] = $request->input('document_back_rejection_reason') ?: $request->admin_message;
            }
        }

        // Document professionnel
        if ($verification->professional_document) {
            $proStatus = $request->input('professional_document_status', $verification->professional_document_status);
            if ($proStatus === 'approved') {
                $updateData['professional_document_status'] = 'approved';
                $updateData['professional_document_rejection_reason'] = null;
            } else {
                $updateData['professional_document_status'] = 'rejected';
                $updateData['professional_document_rejection_reason'] = $request->input('professional_document_rejection_reason') ?: $request->admin_message;
            }
        }

        $verification->update($updateData);

        // Notifier l'utilisateur
        $verification->refresh();
        \App\Support\SafeNotifier::send($verification->user, new \App\Notifications\VerificationDocumentRejected(
            $verification,
            $verification->getRejectedDocuments(),
            $request->admin_message
        ));

        return back()->with('success', 'Le formulaire a été renvoyé à l\'utilisateur pour corrections.');
    }

    // ===== HELPERS =====

    /**
     * Déplacer les documents de vérification du dossier temporaire vers le permanent
     */
    protected function moveVerificationDocsToPerma(IdentityVerification $verification)
    {
        $fields = ['document_front', 'document_back', 'selfie'];
        foreach ($fields as $field) {
            if (! empty($verification->$field) && \Storage::disk(config('filesystems.default', 'public'))->exists($verification->$field)) {
                $newPath = str_replace('verifications-temp/', 'verifications/', $verification->$field);
                // Créer le dossier de destination si nécessaire
                $dir = dirname($newPath);
                if (! \Storage::disk(config('filesystems.default', 'public'))->exists($dir)) {
                    \Storage::disk(config('filesystems.default', 'public'))->makeDirectory($dir);
                }
                \Storage::disk(config('filesystems.default', 'public'))->move($verification->$field, $newPath);
                $verification->$field = $newPath;
            }
        }
        $verification->save();
    }

    /**
     * Vérifie si l'utilisateur actuel est l'admin principal
     */
    protected function isPrincipalAdmin()
    {
        return \Auth::user()->isPrincipalAdmin();
    }

    /**
     * Vérifie si l'utilisateur visualisé est l'admin principal
     */
    public static function isUserPrincipalAdmin($user)
    {
        return $user->email === config('admin.principal_admin.email');
    }

    // =========================================
    // GESTION DES SIGNALEMENTS
    // =========================================

    public function reports(Request $request)
    {
        $query = Report::with(['reporter', 'ad.user'])->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('reason')) {
            $query->where('reason', $request->reason);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('reporter', fn ($r) => $r->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('ad', fn ($r) => $r->where('title', 'like', "%{$search}%"))
                    ->orWhere('reason', 'like', "%{$search}%");
            });
        }

        $reports = $query->paginate(20);

        $stats = [
            'total' => Report::count(),
            'pending' => Report::where('status', 'pending')->count(),
            'resolved' => Report::where('status', 'resolved')->count(),
            'dismissed' => Report::where('status', 'dismissed')->count(),
        ];

        return view('admin.reports.index', compact('reports', 'stats'));
    }

    public function showReport($id)
    {
        $report = Report::with(['reporter', 'ad.user'])->findOrFail($id);

        return view('admin.reports.show', compact('report'));
    }

    public function resolveReport(Request $request, $id)
    {
        $report = Report::findOrFail($id);
        $report->update([
            'status' => 'resolved',
        ]);

        // Si l'admin veut aussi supprimer l'annonce
        if ($request->has('delete_ad') && $report->ad) {
            $report->ad->delete();
        }

        return back()->with('success', 'Signalement traité et marqué comme résolu.');
    }

    public function dismissReport($id)
    {
        $report = Report::findOrFail($id);
        $report->update(['status' => 'dismissed']);

        return back()->with('success', 'Signalement rejeté.');
    }

    public function deleteReport($id)
    {
        $report = Report::findOrFail($id);
        $report->delete();

        return back()->with('success', 'Signalement supprimé.');
    }

    // ===== CONTACT MESSAGES MANAGEMENT =====

    public function contactMessages(Request $request)
    {
        $query = ContactMessage::with('user')->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $messages = $query->paginate(15);

        $stats = [
            'total' => ContactMessage::count(),
            'pending' => ContactMessage::where('status', 'pending')->count(),
            'read' => ContactMessage::where('status', 'read')->count(),
            'replied' => ContactMessage::where('status', 'replied')->count(),
            'closed' => ContactMessage::where('status', 'closed')->count(),
        ];

        return view('admin.contact-messages.index', compact('messages', 'stats'));
    }

    public function showContactMessage($id)
    {
        $contactMessage = ContactMessage::with('user')->findOrFail($id);

        if ($contactMessage->status === 'pending') {
            $contactMessage->update(['status' => 'read']);
        }

        return view('admin.contact-messages.show', compact('contactMessage'));
    }

    public function replyContactMessage(Request $request, $id)
    {
        $validated = $request->validate([
            'admin_reply' => 'required|string|max:10000',
        ]);

        $message = ContactMessage::findOrFail($id);

        if (! filter_var($message->email, FILTER_VALIDATE_EMAIL)) {
            return back()
                ->withInput()
                ->with('error', 'La réponse ne peut pas être envoyée : l’adresse e-mail du visiteur est invalide.');
        }

        try {
            Mail::mailer('contact')
                ->to($message->email, $message->name)
                ->send(new ContactMessageReply($message, $validated['admin_reply']));
        } catch (Throwable $exception) {
            Log::error('Échec de l’envoi d’une réponse à un message de contact.', [
                'contact_message_id' => $message->id,
                'recipient' => $message->email,
                'exception' => $exception->getMessage(),
            ]);

            return back()
                ->withInput()
                ->with('error', 'L’e-mail n’a pas pu être envoyé. Le message reste sans réponse : vérifiez la configuration Zimbra puis réessayez.');
        }

        $message->update([
            'admin_reply' => $validated['admin_reply'],
            'status' => 'replied',
            'replied_at' => now(),
        ]);

        // Si l'auteur du message a un compte, il retrouve aussi la réponse
        // signalée dans ses notifications Prokejem.
        AdminReplyNotification::dispatch(User::where('email', $message->email)->first(), $message);

        return back()->with('success', 'Réponse envoyée avec succès.');
    }

    public function updateContactMessageStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:pending,read,replied,closed',
        ]);

        $message = ContactMessage::findOrFail($id);
        $message->update(['status' => $request->status]);

        return back()->with('success', 'Statut mis à jour.');
    }

    public function deleteContactMessage($id)
    {
        $message = ContactMessage::findOrFail($id);
        $message->delete();

        return redirect()->route('admin.contact-messages')->with('success', 'Message supprimé.');
    }
}
