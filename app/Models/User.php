<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Billable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use Billable, HasFactory, HasPushSubscriptions, Notifiable, SoftDeletes;

    /**
     * Boot the model - Suppression en cascade des données liées
     */
    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty(['phone', 'country', 'password']) && \App\Services\PrincipalFactor::appliesTo($user)
                && request()->attributes->get('principal.http') && request()->attributes->get('principal.confirmed') !== $user->id) {
                throw ValidationException::withMessages(['factor' => 'Confirmez cette modification depuis les réglages de votre compte.']);
            }
            if ($user->isDirty('email') && ($user->isPrincipalAdmin()
                || ($user->getRawOriginal('role') === 'admin' && $user->getRawOriginal('email') === config('admin.principal_admin.email')))) {
                throw ValidationException::withMessages(['email' => 'Cette adresse est réservée au compte principal.']);
            }
        });

        // Lors d'un soft-delete : supprimer les annonces de l'utilisateur
        static::deleting(function (User $user) {
            $user->pushSubscriptions()->delete();

            if (! $user->isForceDeleting()) {
                // Les annonces qui portent une commande à conserver sont seulement dépubliées.
                Ad::removeAllOf($user);
            }
        });

        // Lors d'une suppression définitive (forceDelete)
        static::forceDeleting(function (User $user) {
            // La base efface les commandes d'un compte supprimé définitivement :
            // un compte qui porte une commande à conserver n'est jamais purgé.
            if ($user->hasKeptServiceOrders()) {
                return false;
            }

            // Supprimer les annonces de l'utilisateur
            $user->ads()->delete();

            // Supprimer les transactions de points
            $user->pointTransactions()->delete();

            // Supprimer les services
            $user->services()->delete();

            // Supprimer les photos de réalisations et leurs fichiers.
            $user->professionalRealizations->each->delete();
            PhotoProject::where('user_id', $user->id)->eachById(fn (PhotoProject $project) => $project->delete());

            // Supprimer les avis reçus et donnés
            $user->reviewsReceived()->delete();
            $user->reviewsGiven()->delete();

            // Détacher les badges
            $user->badges()->detach();

            // Détacher les annonces sauvegardées
            $user->savedAds()->detach();

            // Supprimer les alertes sauvegardées
            $user->savedSearches()->delete();

            // Supprimer les messages envoyés
            $user->sentMessages()->delete();

            // Supprimer les conversations où l'utilisateur participe
            Conversation::where('user1_id', $user->id)
                ->orWhere('user2_id', $user->id)
                ->delete();
        });
    }

    /**
     * The attributes that are mass assignable.
     * SECURITY: Sensitive fields (role, is_verified, admin_privileges, etc.)
     * are intentionally excluded - they must be set explicitly.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'stripe_id',
        'stripe_connect_account_id',
        'stripe_connect_onboarding_completed_at',
        'stripe_connect_payouts_enabled',
        'stripe_connect_charges_enabled',
        'referral_code',
        'referred_by_user_id',
        'referral_bonus_granted_at',
        'first_qualifying_purchase_at',
        'password',
        'phone',
        'address',
        'postal_code',
        'avatar',
        'bio',
        'location_preference',
        'preferred_categories',
        'user_type',
        'is_service_provider',
        'service_provider_since',
        'provider',
        'provider_id',
        // Champs profils professionnels
        'account_type',
        'business_type',
        'company_name',
        'siret',
        'tva_number',
        'business_sector',
        'service_category',
        'service_subcategories',
        'kbis_document',
        'id_document',
        'newsletter_subscribed',
        'offers_subscribed',
        'draft_reminders_enabled',
        'email_notifications',
        'profile_public',
        'show_email',
        'show_phone',
        // Champs profil complet
        'profession',
        'country',
        'city',
        'profile_completed',
        'profile_completed_at',
        // Géolocalisation automatique
        'latitude',
        'longitude',
        'detected_city',
        'detected_country',
        'geo_radius',
        'geo_source',
        'geo_detected_at',
        // Champs pro dashboard
        'pro_onboarding_completed',
        'pro_onboarding_step',
        'pro_onboarding_skipped',
        'pro_subscription_plan',
        'pro_notifications_realtime',
        'pro_notifications_email',
        'muted_bell_categories',
        'pro_notifications_sms',
        'pro_phone_sms',
        'pro_service_categories',
        'pro_intervention_radius',
        'pro_status',
        'website_url',
        'social_links',
        'insurance_number',
        'hourly_rate',
        'show_hourly_rate',
        'specialties',
        'years_experience',
        'pro_terms_accepted_at',
        'pro_terms_version',
        'pro_terms_ip',
        // Champs outil devis/facture
        'free_quotes_used',
        'paid_quotes_remaining',
        // Verification flags
        'is_verified',
        'identity_verified',
        'identity_verified_at',
        'pro_verified',
        'pro_verified_at',
        // Email verification code
        'email_verification_code',
        'email_verification_code_expires_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Expose private fields only through an explicit, authorised response.
        'email', 'phone', 'address', 'latitude', 'longitude', 'pro_phone_sms',
        'id_document', 'kbis_document', 'email_verification_code', 'email_verification_code_expires_at',
        'provider_id', 'admin_privileges',
        'admin_profile_visible',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'avatar_removed_at' => 'datetime',
            'stripe_connect_onboarding_completed_at' => 'datetime',
            'email_verification_code_expires_at' => 'datetime',
            'referral_bonus_granted_at' => 'datetime',
            'first_qualifying_purchase_at' => 'datetime',
            'password' => 'hashed',
            'is_verified' => 'boolean',
            'identity_verified' => 'boolean',
            'identity_verified_at' => 'datetime',
            'pro_terms_accepted_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'is_active' => 'boolean',
            'email_notifications' => 'boolean',
            'profile_public' => 'boolean',
            'admin_profile_visible' => 'boolean',
            'profile_shares' => 'integer',
            'show_email' => 'boolean',
            'show_phone' => 'boolean',
            'preferred_categories' => 'array',
            'admin_privileges' => 'array',
            'is_service_provider' => 'boolean',
            'service_provider_since' => 'datetime',
            'service_provider_verified' => 'boolean',
            'pro_verified' => 'boolean',
            'service_subcategories' => 'array',
            'pro_verified_at' => 'datetime',
            'can_boost_ads' => 'boolean',
            'newsletter_subscribed' => 'boolean',
            'offers_subscribed' => 'boolean',
            'draft_reminders_enabled' => 'boolean',
            'stripe_connect_payouts_enabled' => 'boolean',
            'stripe_connect_charges_enabled' => 'boolean',
            'profile_completed' => 'boolean',
            'profile_completed_at' => 'datetime',
            'pro_onboarding_completed' => 'boolean',
            'pro_onboarding_skipped' => 'boolean',
            'pro_onboarding_step' => 'integer',
            'pro_notifications_realtime' => 'boolean',
            'pro_notifications_email' => 'boolean',
            'muted_bell_categories' => 'array',
            'pro_notifications_sms' => 'boolean',
            'pro_service_categories' => 'array',
            'social_links' => 'array',
            'specialties' => 'array',
            'hourly_rate' => 'decimal:2',
            'show_hourly_rate' => 'boolean',
            'years_experience' => 'integer',
            'pro_intervention_radius' => 'integer',
            'free_quotes_used' => 'integer',
            'paid_quotes_remaining' => 'integer',
        ];
    }

    /**
     * Vérifie si l'utilisateur est inscrit via OAuth (Google)
     */
    public function isOAuthUser(): bool
    {
        return ! empty($this->provider);
    }

    /**
     * Vérifie si l'utilisateur OAuth doit compléter son profil
     */
    public function needsProfileCompletion(): bool
    {
        return $this->isOAuthUser() && ! $this->profile_completed && ! $this->is_service_provider;
    }

    public function publicHourlyRate(): ?string
    {
        $rate = (float) $this->hourly_rate;
        if ($rate <= 0 || ! ($this->show_hourly_rate ?? true)) {
            return null;
        }

        return number_format($rate, floor($rate) === $rate ? 0 : 2, ',', ' ');
    }

    /**
     * Le badge public « Profil vérifié » est accordé après validation d'identité.
     */
    public function hasVerifiedProfileBadge(): bool
    {
        return (bool) ($this->is_verified || $this->identity_verified);
    }

    /**
     * Un profil n'est proposé aux moteurs de recherche que s'il a quelque chose à
     * montrer : un métier, une compétence active ou une présentation. Un compte
     * tout juste créé, sans rien de cela, reste consultable mais n'est pas indexé.
     */
    public function hasIndexableProfile(): bool
    {
        return filled($this->profession)
            || filled($this->service_category)
            || filled($this->bio)
            || $this->services()->where('is_active', true)->exists();
    }

    /** Même règle que hasIndexableProfile(), pour une requête (sitemap). */
    public function scopeWithIndexableProfile($query)
    {
        $table = $query->getModel()->getTable();

        return $query->where(fn ($profile) => $profile
            ->whereRaw("TRIM(COALESCE({$table}.profession, '')) <> ''")
            ->orWhereRaw("TRIM(COALESCE({$table}.service_category, '')) <> ''")
            ->orWhereRaw("TRIM(COALESCE({$table}.bio, '')) <> ''")
            ->orWhereHas('services', fn ($services) => $services->where('is_active', true)));
    }

    /** Membres qui portent le badge « Profil vérifié » : même règle que hasVerifiedProfileBadge(). */
    public function scopeWithVerifiedProfileBadge($query)
    {
        return $query->where(fn ($q) => $q->where('is_verified', true)->orWhere('identity_verified', true));
    }

    public function scopeWithoutVerifiedProfileBadge($query)
    {
        return $query->where(fn ($q) => $q->where(fn ($w) => $w->where('is_verified', false)->orWhereNull('is_verified'))
            ->where(fn ($w) => $w->where('identity_verified', false)->orWhereNull('identity_verified')));
    }

    /**
     * Le profil sert à proposer des services ou à demander séparément le badge.
     *
     * @return array<int, array{field: string, label: string}>
     */
    public function profileMissingFields(): array
    {
        $requirements = [
            ['field' => 'name', 'label' => 'Nom complet', 'complete' => filled($this->name)],
            ['field' => 'email', 'label' => 'Adresse e-mail', 'complete' => filled($this->email)],
            ['field' => 'phone', 'label' => 'Numéro de téléphone', 'complete' => filled($this->phone)],
            ['field' => 'avatar', 'label' => 'Photo de profil', 'complete' => filled($this->avatar)],
            ['field' => 'bio', 'label' => 'Présentation du profil', 'complete' => filled($this->bio)],
            ['field' => 'country', 'label' => 'Pays / Département', 'complete' => filled($this->country)],
            ['field' => 'city', 'label' => 'Ville', 'complete' => filled($this->city)],
            ['field' => 'address', 'label' => 'Adresse', 'complete' => filled($this->address)],
            ['field' => 'postal_code', 'label' => 'Code postal', 'complete' => filled($this->postal_code)],
        ];

        return collect($requirements)
            ->reject(fn (array $requirement) => $requirement['complete'])
            ->map(fn (array $requirement) => [
                'field' => $requirement['field'],
                'label' => $requirement['label'],
            ])
            ->values()
            ->all();
    }

    public function hasCompleteProfile(): bool
    {
        return $this->profileMissingFields() === [];
    }

    /**
     * Relation avec les services/compétences du prestataire
     */
    public function services()
    {
        return $this->hasMany(UserService::class);
    }

    /**
     * Photos de travaux affichées sur le profil public du prestataire.
     */
    public function professionalRealizations(): HasMany
    {
        return $this->hasMany(ProfessionalRealization::class)
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * Services actifs du prestataire
     */
    public function activeServices()
    {
        return $this->hasMany(UserService::class)->where('is_active', true);
    }

    /**
     * Vérifie si l'utilisateur est un prestataire (particulier ou pro)
     */
    public function isServiceProvider(): bool
    {
        return $this->is_service_provider || $this->user_type === 'professionnel';
    }

    public function canPublishProfessionalOffer(): bool
    {
        return $this->isServiceProvider()
            || $this->hasActiveProSubscription()
            || $this->hasCompletedProOnboarding()
            || ! in_array(strtolower((string) $this->plan), ['', 'free'], true);
    }

    /**
     * Vérifie si l'utilisateur est un particulier prestataire
     */
    public function isParticulierPrestataire(): bool
    {
        return $this->is_service_provider
            && $this->user_type !== 'professionnel'
            && $this->account_type !== 'professionnel';
    }

    /**
     * Vérifie si l'utilisateur est un professionnel (entreprise ou auto-entrepreneur)
     */
    public function isProfessionnel(): bool
    {
        return $this->account_type === 'professionnel';
    }

    /**
     * Conditions manquantes avant l'émission d'un document commercial officiel.
     * Les brouillons restent disponibles pour préparer l'activité avant immatriculation.
     *
     * @return array<int, string>
     */
    public function proCommercialMissingRequirements(): array
    {
        $missing = [];

        if (! $this->isProfessionnel()) {
            $missing[] = 'Déclarer un statut professionnel';
        }
        if (! $this->hasCompleteProfile()) {
            $missing[] = 'Compléter toutes les informations du profil';
        }
        if (blank($this->company_name)) {
            $missing[] = 'Renseigner la raison sociale';
        }
        if (! $this->hasValidBusinessRegistrationNumber()) {
            $missing[] = 'Renseigner un numéro d’immatriculation valide (SIRET à 14 chiffres pour la France)';
        }
        if (blank($this->address) || blank($this->city) || blank($this->country)) {
            $missing[] = 'Renseigner l’adresse professionnelle complète';
        }
        if (! $this->hasAcceptedCurrentProTerms()) {
            $missing[] = 'Accepter les conditions de l’Espace PRO en vigueur';
        }

        return array_values(array_unique($missing));
    }

    public function hasAcceptedCurrentProTerms(): bool
    {
        return $this->pro_terms_accepted_at !== null
            && hash_equals((string) config('legal.pro_terms_version'), (string) $this->pro_terms_version);
    }

    public function canIssueCommercialDocuments(): bool
    {
        return $this->proCommercialMissingRequirements() === [];
    }

    public function hasValidBusinessRegistrationNumber(): bool
    {
        return self::validBusinessRegistrationNumber((string) $this->siret, (string) $this->country);
    }

    public static function validBusinessRegistrationNumber(string $number, string $country): bool
    {
        $number = preg_replace('/[^A-Z0-9]/i', '', $number);
        if ($number === '') {
            return false;
        }

        $country = Str::lower(Str::ascii($country));
        if (in_array($country, ['france', 'mayotte'], true)) {
            return (bool) preg_match('/^\d{14}$/', $number);
        }

        return (bool) preg_match('/^[A-Z0-9]{4,64}$/i', $number);
    }

    /** @return array<string, mixed> */
    /**
     * Taux de TVA proposé par défaut sur un nouveau devis ou une nouvelle
     * facture : 0 % sans numéro de TVA pour un auto-entrepreneur (franchise en
     * base) et pour tout compte qui n'est pas professionnel (un particulier ne
     * collecte pas la TVA), 20 % sinon. Le membre reste libre de le changer.
     */
    public function defaultVatRate(): float
    {
        if (filled($this->tva_number)) {
            return 20.0;
        }

        return ($this->business_type === 'auto_entrepreneur' || ! $this->isProfessionnel()) ? 0.0 : 20.0;
    }

    public function commercialIdentitySnapshot(): array
    {
        return [
            'name' => $this->name,
            'company_name' => $this->company_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'country' => $this->country,
            'siret' => $this->siret,
            'tva_number' => $this->tva_number,
            'business_type' => $this->business_type,
            'insurance_number' => $this->insurance_number,
        ];
    }

    /**
     * Vérifie si l'utilisateur est une entreprise
     */
    public function isEntreprise(): bool
    {
        return $this->account_type === 'professionnel' && $this->business_type === 'entreprise';
    }

    public function isIndividualBusiness(): bool
    {
        return $this->isEntreprise() && $this->professional_form === 'ei';
    }

    /**
     * Vérifie si l'utilisateur est un auto-entrepreneur
     */
    public function isAutoEntrepreneur(): bool
    {
        return $this->account_type === 'professionnel' && $this->business_type === 'auto_entrepreneur';
    }

    /**
     * Vérifie si l'utilisateur est un particulier (non professionnel)
     */
    public function isParticulier(): bool
    {
        return $this->account_type === 'particulier';
    }

    /** Valeurs de `user_type` qui désignent un compte professionnel. */
    public const PROFESSIONAL_USER_TYPES = ['professionnel', 'entreprise'];

    /**
     * Compte inscrit comme professionnel (entreprise ou auto-entrepreneur).
     * Un particulier qui propose des services reste un particulier.
     */
    public function isRegisteredAsProfessional(): bool
    {
        return $this->account_type === 'professionnel'
            || in_array($this->user_type, self::PROFESSIONAL_USER_TYPES, true);
    }

    /** Comptes inscrits comme professionnels. */
    public function scopeProfessionnels($query)
    {
        return $query->where(fn ($q) => $q
            ->where('users.account_type', 'professionnel')
            ->orWhereIn('users.user_type', self::PROFESSIONAL_USER_TYPES));
    }

    /**
     * Comptes particuliers : tous ceux qui ne sont pas professionnels.
     * Les deux portées se complètent : leur somme est le nombre d'inscrits.
     */
    public function scopeParticuliers($query)
    {
        return $query
            ->where(fn ($q) => $q->whereNull('users.account_type')->orWhere('users.account_type', '!=', 'professionnel'))
            ->where(fn ($q) => $q->whereNull('users.user_type')->orWhereNotIn('users.user_type', self::PROFESSIONAL_USER_TYPES));
    }

    /**
     * Vérifie si le profil professionnel est vérifié
     */
    public function isProVerified(): bool
    {
        return $this->pro_verified === true;
    }

    /**
     * Retourne le libellé du type de compte
     */
    public function getAccountTypeLabel(): string
    {
        if ($this->isIndividualBusiness()) {
            return 'Entreprise individuelle';
        }
        if ($this->isEntreprise()) {
            return 'Entreprise';
        } elseif ($this->isAutoEntrepreneur()) {
            return 'Auto-entrepreneur';
        }

        if ($this->isParticulierPrestataire()) {
            return 'Particulier prestataire';
        }

        if ($this->isProfessionnel() || $this->user_type === 'professionnel') {
            return 'Professionnel';
        }

        return 'Particulier';
    }

    /**
     * Retourne le nombre maximum d'annonces actives autorisées
     */
    public function getMaxActiveAds(): int
    {
        // Entreprise vérifiée: illimité (1000)
        if ($this->isEntreprise() && $this->isProVerified()) {
            return 1000;
        }
        // Entreprise non vérifiée: 20
        if ($this->isEntreprise()) {
            return 20;
        }
        // Auto-entrepreneur vérifié: 15
        if ($this->isAutoEntrepreneur() && $this->isProVerified()) {
            return 15;
        }
        // Auto-entrepreneur non vérifié: 10
        if ($this->isAutoEntrepreneur()) {
            return 10;
        }

        // Particulier: 5
        return $this->max_active_ads ?? 5;
    }

    /**
     * Vérifie si l'utilisateur peut publier une nouvelle annonce
     */
    public function canPublishNewAd(): bool
    {
        $activeAdsCount = $this->ads()->marketplaceActive()->count();

        return $activeAdsCount < $this->getMaxActiveAds();
    }

    /**
     * Récupère les catégories principales où l'utilisateur offre des services
     */
    public function getServiceCategories()
    {
        return $this->services()->active()->pluck('main_category')->unique();
    }

    /**
     * Récupère les sous-catégories où l'utilisateur offre des services
     */
    public function getServiceSubcategories()
    {
        return $this->services()->active()->pluck('subcategory');
    }

    /**
     * Vérifie si l'utilisateur offre un service dans une catégorie
     */
    public function offersServiceIn($categoryOrSubcategory): bool
    {
        return $this->services()
            ->active()
            ->where(function ($q) use ($categoryOrSubcategory) {
                $q->where('main_category', $categoryOrSubcategory)
                    ->orWhere('subcategory', $categoryOrSubcategory);
            })
            ->exists();
    }

    /**
     * Vérifie si l'utilisateur est l'administrateur principal
     */
    public function isPrincipalAdmin(): bool
    {
        return $this->isAdmin() && filled($this->email) && $this->email === config('admin.principal_admin.email');
    }

    /**
     * Vérifie si l'utilisateur a un privilège admin spécifique
     */
    public function hasAdminPrivilege(string $privilege): bool
    {
        if (! $this->isAdmin()) {
            return false;
        }
        // L'admin principal a tous les privilèges
        if ($this->isPrincipalAdmin()) {
            return true;
        }

        // Les autres admins ont des privilèges spécifiques
        return in_array($privilege, $this->adminPrivilegeList(), true);
    }

    /**
     * Liste des privilèges admin, toujours sous forme de tableau.
     *
     * Les privilèges ont longtemps été enregistrés encodés deux fois (une
     * chaîne JSON dans une colonne déjà convertie en tableau) : la valeur
     * relue était alors une chaîne. Les deux formats sont acceptés ici.
     */
    public function adminPrivilegeList(): array
    {
        $privileges = $this->admin_privileges;

        if (is_string($privileges)) {
            $privileges = json_decode($privileges, true);
        }

        return is_array($privileges) && array_is_list($privileges) ? $privileges : [];
    }

    public function canManageMember(User $member): bool
    {
        return $this->hasAdminPrivilege('manage_users') && ! $member->isPrincipalAdmin()
            && (! $member->isAdmin() || $this->isPrincipalAdmin());
    }

    public function isInvisibleAdmin(): bool
    {
        return $this->isAdmin() && ! $this->admin_profile_visible;
    }

    public function hasPublicProfile(): bool
    {
        return $this->profile_public && ! $this->isInvisibleAdmin();
    }

    public function scopeInvisibleAdmins($query)
    {
        return $query->where('users.role', 'admin')->where('users.admin_profile_visible', false);
    }

    public function scopeWithoutInvisibleAdmins($query)
    {
        return $query->whereNot(fn ($users) => $users->invisibleAdmins());
    }

    public function isAdmin()
    {
        return $this->role === 'admin';
    }

    /** Ce membre a-t-il accepté cette version des conditions d'utilisation ? */
    public function hasAcceptedTerms(TermsVersion $version): bool
    {
        return (int) $this->accepted_terms_version_id === (int) $version->id;
    }

    /** Enregistre l'acceptation, avec sa preuve (date, adresse IP, origine). */
    public function acceptTerms(TermsVersion $version, ?string $ip, string $source): void
    {
        TermsAcceptance::firstOrCreate(
            ['user_id' => $this->id, 'terms_version_id' => $version->id],
            ['accepted_at' => now(), 'ip' => $ip, 'source' => $source]
        );
        $this->forceFill([
            'accepted_terms_version_id' => $version->id,
            'terms_accepted_at' => now(),
            'terms_accepted_version' => $version->version,
            'terms_accepted_ip' => $ip,
        ])->saveQuietly();
    }

    /**
     * Acceptation des conditions en vigueur : la version publiée par l'administrateur
     * s'il y en a une, sinon le texte daté de la page des conditions. La preuve est
     * enregistrée dans les deux cas.
     */
    public function acceptCurrentTerms(?string $ip, string $source): void
    {
        if ($version = TermsVersion::current()) {
            $this->acceptTerms($version, $ip, $source);

            return;
        }

        $this->forceFill([
            'terms_accepted_at' => now(),
            'terms_accepted_version' => mb_substr((string) config('legal.terms_updated'), 0, 32),
            'terms_accepted_ip' => $ip,
        ])->saveQuietly();
    }

    /**
     * Un compte ouvert avec Google n'a coché aucune case : il doit accepter les
     * conditions une première fois avant d'utiliser le site. Ce n'est pas une
     * nouvelle version, c'est la fin de l'inscription : ni la date d'entrée en
     * vigueur ni la suspension décidée par l'administrateur ne s'y appliquent.
     */
    public function needsInitialTermsAcceptance(): bool
    {
        return $this->isOAuthUser()
            && $this->terms_accepted_at === null
            && $this->accepted_terms_version_id === null;
    }

    public function ads()
    {
        return $this->hasMany(Ad::class);
    }

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function referredUsers()
    {
        return $this->hasMany(User::class, 'referred_by_user_id');
    }

    public function referralRewardsEarned()
    {
        return $this->hasMany(ReferralReward::class, 'referrer_user_id');
    }

    public function referralRewardsTriggered()
    {
        return $this->hasMany(ReferralReward::class, 'referee_user_id');
    }

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function badges()
    {
        return $this->belongsToMany(Badge::class)
            ->withPivot('earned_at');
    }

    public function addPoints($points, $type, $description, $source = null)
    {
        // Enregistrer uniquement les paiements historiques déjà engagés sur Stripe.
        // Ce solde ne peut plus être dépensé.
        if ($type !== 'purchase' || $source !== 'stripe') {
            return;
        }

        $this->total_points += $points;
        $this->available_points += $points;

        $this->save();

        // Créer la transaction
        $this->pointTransactions()->create([
            'points' => $points,
            'type' => $type,
            'description' => $description,
            'source' => $source,
        ]);

    }

    public function spendPoints($points, $type, $description)
    {
        // Old balances no longer purchase any entitlement.
        return false;
    }

    public function checkLevelUp()
    {
        return false;
    }

    public function checkBadges()
    {
        // No new points-based badges are granted.
    }

    public function hasBadge($badgeName)
    {
        return $this->badges()->where('name', $badgeName)->exists();
    }

    public function resetDailyPoints()
    {
        $this->daily_points = 0;
        $this->last_daily_reset = now();
        $this->save();
    }

    // Relations de messagerie
    public function conversations()
    {
        return Conversation::where('user1_id', $this->id)
            ->orWhere('user2_id', $this->id);
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Messages reçus par l'utilisateur (via conversations)
     */
    public function receivedMessages()
    {
        return Message::whereHas('conversation', function ($query) {
            $query->where('user1_id', $this->id)
                ->orWhere('user2_id', $this->id);
        })->where('sender_id', '!=', $this->id);
    }

    public function unreadMessagesCount()
    {
        return Message::whereHas('conversation', function ($query) {
            $query->where('user1_id', $this->id)
                ->orWhere('user2_id', $this->id);
        })->where('sender_id', '!=', $this->id)
            ->where('is_read', false)
            ->count();
    }

    public function canSendMessage()
    {
        // Messagerie gratuite pour tous les utilisateurs connectés
        return true;
    }

    /** Legacy alias for the active paid subscription. */
    public function hasActiveSubscription()
    {
        return $this->hasActiveProSubscription();
    }

    /** Premium requires an active Pro subscription, never a points balance. */
    public function isPremium(): bool
    {
        return $this->hasActiveProSubscription();
    }

    /**
     * Annonces sauvegardées par l'utilisateur
     */
    public function savedAds()
    {
        return $this->belongsToMany(Ad::class, 'saved_ads')->withTimestamps();
    }

    public function savedSearches()
    {
        return $this->hasMany(SavedSearch::class);
    }

    /** Commandes du compte, comme client ou comme prestataire, dans les statuts donnés. */
    private function serviceOrdersIn(array $statuses)
    {
        return ServiceOrder::whereIn('status', $statuses)
            ->where(fn ($orders) => $orders->where('buyer_id', $this->id)->orWhere('seller_id', $this->id));
    }

    /** Le compte a-t-il une commande en cours, comme client ou comme prestataire ? */
    public function hasOpenServiceOrders(): bool
    {
        return $this->serviceOrdersIn(ServiceOrder::OPEN_STATUSES)->exists();
    }

    /** Le compte porte-t-il une commande à conserver (en cours, terminée ou remboursée) ? */
    public function hasKeptServiceOrders(): bool
    {
        return $this->serviceOrdersIn(ServiceOrder::KEPT_STATUSES)->exists();
    }

    public function serviceOrdersPlaced()
    {
        return $this->hasMany(ServiceOrder::class, 'buyer_id');
    }

    public function serviceOrdersReceived()
    {
        return $this->hasMany(ServiceOrder::class, 'seller_id');
    }

    /**
     * Avis reçus par l'utilisateur
     */
    public function reviewsReceived()
    {
        return $this->hasMany(Review::class, 'reviewed_user_id');
    }

    /**
     * Avis vérifiés reçus : uniquement ceux laissés par des utilisateurs
     * ayant publié au moins une annonce OU ayant effectué au moins un paiement.
     * Ceci empêche les avis abusifs de comptes fantômes.
     */
    public function verifiedReviewsReceived()
    {
        return $this->hasMany(Review::class, 'reviewed_user_id')
            ->whereNotNull('service_order_id')
            ->whereHas('serviceOrder', function ($query) {
                $query->where('status', ServiceOrder::STATUS_COMPLETED)
                    ->where('payment_status', ServiceOrder::PAYMENT_RELEASED);
            });
    }

    /**
     * Vues de profil dedoublonnees (une ligne par visiteur et par jour).
     */
    public function profileViews()
    {
        return $this->hasMany(ProfileView::class, 'profile_user_id');
    }

    /**
     * Nombre de vues de profil depuis une date donnee (incluse).
     */
    public function profileViewsSince(\Carbon\CarbonInterface $since): int
    {
        return $this->profileViews()
            ->where('viewed_on', '>=', $since->toDateString())
            ->count();
    }

    /**
     * Nombre de vues de profil depuis le premier jour du mois en cours.
     */
    public function profileViewsThisMonth(): int
    {
        return $this->profileViewsSince(now()->startOfMonth());
    }

    /**
     * Avis donnés par l'utilisateur
     */
    public function reviewsGiven()
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    /**
     * Transactions de paiement de l'utilisateur
     */
    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Vérifie si l'utilisateur a sauvegardé une annonce
     */
    public function hasSavedAd(Ad $ad): bool
    {
        return $this->savedAds()->where('ad_id', $ad->id)->exists();
    }

    /**
     * Sauvegarder/Retirer une annonce des favoris
     */
    public function toggleSaveAd(Ad $ad): bool
    {
        if ($this->hasSavedAd($ad)) {
            $this->savedAds()->detach($ad->id);

            return false; // Retirée
        } else {
            $this->savedAds()->attach($ad->id);

            return true; // Sauvegardée
        }
    }

    // =========================================
    // RELATIONS PRO DASHBOARD
    // =========================================

    /**
     * Clients du professionnel
     */
    public function proClients()
    {
        return $this->hasMany(ProClient::class, 'provider_id');
    }

    /**
     * Devis créés par le professionnel
     */
    public function proQuotes()
    {
        return $this->hasMany(ProQuote::class);
    }

    /** Modèles de devis réutilisables (Premium). */
    public function proQuoteTemplates()
    {
        return $this->hasMany(ProQuoteTemplate::class);
    }

    /**
     * Factures créées par le professionnel
     */
    public function proInvoices()
    {
        return $this->hasMany(ProInvoice::class);
    }

    /**
     * Documents du professionnel
     */
    public function proDocuments()
    {
        return $this->hasMany(ProDocument::class);
    }

    /**
     * Abonnement pro actif
     */
    public function proSubscription()
    {
        // La contrainte « en cours » doit être dans la sous-requête : sinon un accès
        // déjà payé qui commence plus tard (id plus grand) masque l'accès en cours.
        return $this->hasOne(ProSubscription::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->currentlyActive());
    }

    /**
     * Tous les abonnements pro
     */
    public function proSubscriptions()
    {
        return $this->hasMany(ProSubscription::class);
    }

    /**
     * Vérifie si le pro a un abonnement actif
     */
    public function hasActiveProSubscription(): bool
    {
        return $this->proSubscriptions()->currentlyActive()->exists();
    }

    public const FREE_PHOTOS_PER_AD = 2;

    public const PREMIUM_PHOTOS_PER_AD = 4;

    /**
     * Nombre de photos autorisées par annonce (offre ou demande) : la même
     * règle pour tous les formulaires de publication et de modification.
     */
    public function maxPhotosPerAd(): int
    {
        return $this->hasActiveProSubscription() ? self::PREMIUM_PHOTOS_PER_AD : self::FREE_PHOTOS_PER_AD;
    }

    public function subscriptionForManagement(): ?ProSubscription
    {
        return $this->proSubscriptions()->billingOpen()->latest('id')->first()
            ?? $this->proSubscription()->first();
    }

    /**
     * Vérifie si l'onboarding pro est complété
     */
    public function hasCompletedProOnboarding(): bool
    {
        return (bool) $this->pro_onboarding_completed;
    }

    /**
     * Smart check: devrait-on afficher le modal de sélection de catégories ?
     * Vérifie intelligemment si l'utilisateur a VRAIMENT besoin de choisir ses catégories
     * en tenant compte de TOUTES les sources possibles (onboarding, inscription, profil).
     */
    public function shouldShowCategorySelectionModal(): bool
    {
        // Pas un professionnel → jamais afficher
        if ($this->account_type !== 'professionnel') {
            return false;
        }

        // L'onboarding complet n'est pas terminé → le modal d'onboarding principal s'en charge
        if (! $this->hasCompletedProOnboarding()) {
            return false;
        }

        // Si service_category est déjà rempli → pas besoin
        if (! empty($this->service_category)) {
            return false;
        }

        // Si pro_service_categories est rempli (via onboarding) → pas besoin non plus
        if (! empty($this->pro_service_categories) && is_array($this->pro_service_categories) && count($this->pro_service_categories) > 0) {
            return false;
        }

        // Si l'utilisateur a un abonnement actif → il a déjà tout configuré
        if ($this->hasActiveProSubscription()) {
            return false;
        }

        // Si l'utilisateur a des services enregistrés → il a déjà configuré
        if ($this->services()->exists()) {
            return false;
        }

        // Aucune catégorie trouvée nulle part → afficher le modal
        return true;
    }

    /**
     * Should the onboarding modal be shown?
     * Shows for professionals who haven't completed AND haven't permanently dismissed
     */
    public function shouldShowOnboardingModal(): bool
    {
        if (! $this->isProfessionnel() && ! $this->isServiceProvider()) {
            return false;
        }
        if ($this->hasCompletedProOnboarding()) {
            return false;
        }

        return true;
    }

    /**
     * Smart suggestion engine - returns prioritized suggestions for the professional
     */
    public function getProSuggestions(): array
    {
        $suggestions = [];

        if (! $this->isProfessionnel() && ! $this->isServiceProvider()) {
            return $suggestions;
        }

        $hasServiceCategories = ! empty($this->service_category)
            || (! empty($this->pro_service_categories) && count((array) $this->pro_service_categories) > 0)
            || $this->services()->where('is_active', true)->exists();

        // 1. Complete onboarding
        if (! $this->hasCompletedProOnboarding()) {
            $step = $this->pro_onboarding_step ?? 0;
            $suggestions[] = [
                'id' => 'complete_onboarding',
                'priority' => 100,
                'type' => 'warning',
                'icon' => 'fas fa-magic',
                'title' => $step > 0
                    ? 'Reprendre la configuration (étape '.$step.'/6)'
                    : 'Configurer votre espace professionnel',
                'description' => 'Complétez votre profil pour recevoir des demandes de clients près de chez vous.',
                'action' => 'openOnboardingModal('.max($step, 1).')',
                'action_label' => $step > 0 ? 'Reprendre' : 'Commencer',
                'color' => '#6366f1',
            ];
        }

        // 2. Missing phone
        if (empty($this->phone)) {
            $suggestions[] = [
                'id' => 'add_phone',
                'priority' => 80,
                'type' => 'tip',
                'icon' => 'fas fa-phone',
                'title' => 'Ajoutez votre numéro de téléphone',
                'description' => 'Les clients préfèrent les professionnels joignables par téléphone.',
                'action' => "window.location.href='".route('pro.profile.edit')."'",
                'action_label' => 'Ajouter',
                'color' => '#10b981',
            ];
        }

        // 3. Missing categories
        if (! $hasServiceCategories) {
            $suggestions[] = [
                'id' => 'add_categories',
                'priority' => 85,
                'type' => 'warning',
                'icon' => 'fas fa-tags',
                'title' => 'Sélectionnez vos catégories de métier',
                'description' => 'Sans catégories, les clients ne peuvent pas vous trouver.',
                'action' => 'openOnboardingModal(3)',
                'action_label' => 'Choisir',
                'color' => '#ef4444',
            ];
        }

        // 4. No location
        if (! $this->hasGeoLocation() && empty($this->city)) {
            $suggestions[] = [
                'id' => 'add_location',
                'priority' => 75,
                'type' => 'tip',
                'icon' => 'fas fa-map-marker-alt',
                'title' => 'Indiquez votre zone d\'intervention',
                'description' => 'Définissez votre localisation pour recevoir des demandes locales.',
                'action' => 'openOnboardingModal(2)',
                'action_label' => 'Localiser',
                'color' => '#3b82f6',
            ];
        }

        // 5. Profile not verified
        if (! $this->isProVerified()) {
            $suggestions[] = [
                'id' => 'verify_profile',
                'priority' => 60,
                'type' => 'tip',
                'icon' => 'fas fa-shield-alt',
                'title' => 'Faites vérifier votre profil',
                'description' => 'La vérification rassure les clients et augmente vos chances d\'être contacté.',
                'action' => "window.location.href='".route('verification.index')."'",
                'action_label' => 'Vérifier',
                'color' => '#14b8a6',
            ];
        }

        // 6. No bio
        if (empty($this->bio)) {
            $suggestions[] = [
                'id' => 'add_bio',
                'priority' => 50,
                'type' => 'tip',
                'icon' => 'fas fa-pen',
                'title' => 'Ajoutez une description',
                'description' => 'Présentez-vous pour gagner la confiance de vos futurs clients.',
                'action' => "window.location.href='".route('pro.profile.edit')."'",
                'action_label' => 'Rédiger',
                'color' => '#8b5cf6',
            ];
        }

        // 7. No active ads
        if ($this->ads()->where('status', 'active')->count() === 0 && $this->hasCompletedProOnboarding()) {
            $suggestions[] = [
                'id' => 'create_ad',
                'priority' => 55,
                'type' => 'info',
                'icon' => 'fas fa-bullhorn',
                'title' => 'Publiez votre première annonce',
                'description' => 'Mettez en avant vos services pour attirer plus de clients.',
                'action' => "window.location.href='".route('ads.create')."'",
                'action_label' => 'Publier',
                'color' => '#f97316',
            ];
        }

        // 8. Premium arrive après les actions essentielles et uniquement si
        // la commercialisation est réellement activée dans l'administration.
        $isReadyToDiscoverPremium = $this->hasCompletedProOnboarding()
            && $hasServiceCategories
            && ($this->hasGeoLocation() || ! empty($this->city))
            && ! empty($this->bio);

        if (\App\Support\PlatformFeatures::proSubscriptionsEnabled()
            && ! $this->hasActiveProSubscription()
            && $isReadyToDiscoverPremium) {
            $suggestions[] = [
                'id' => 'get_subscription',
                'priority' => 20,
                'type' => 'info',
                'icon' => 'fas fa-crown',
                'title' => 'Découvrez Prokejem Premium',
                'description' => 'Débloquez la priorité dans les suggestions, le badge Premium et les outils professionnels inclus.',
                'action' => "window.location.href='".route('pro.subscription')."'",
                'action_label' => 'Comparer les offres',
                'color' => '#f59e0b',
            ];
        }

        // Sort by priority descending
        usort($suggestions, fn ($a, $b) => $b['priority'] - $a['priority']);

        return $suggestions;
    }

    /**
     * Get profile completion percentage
     */
    public function getProProfileCompletionPercent(): int
    {
        $hasServiceCategories = ! empty($this->service_category)
            || (! empty($this->pro_service_categories) && count((array) $this->pro_service_categories) > 0)
            || $this->services()->where('is_active', true)->exists();

        $fields = [
            ! empty($this->company_name) || ! empty($this->name),
            ! empty($this->email),
            ! empty($this->phone),
            ! empty($this->city) || ! empty($this->detected_city),
            ! empty($this->address),
            ! empty($this->bio),
            $hasServiceCategories,
            $this->hasGeoLocation(),
            ! empty($this->avatar),
            $this->isProVerified(),
            $this->hasCompletedProOnboarding(),
        ];
        $total = count($fields);
        $filled = count(array_filter($fields));

        return (int) round(($filled / $total) * 100);
    }

    // =========================================
    // GÉOLOCALISATION
    // =========================================

    /**
     * Vérifie si l'utilisateur a des coordonnées GPS
     */
    public function hasGeoLocation(): bool
    {
        return ! is_null($this->latitude) && ! is_null($this->longitude)
            && $this->latitude != 0 && $this->longitude != 0;
    }

    /**
     * Retourne le rayon de recherche préféré (en km)
     */
    public function getGeoRadius(): int
    {
        return $this->geo_radius ?? 50;
    }

    /**
     * Retourne le nom de la ville détectée ou renseignée
     */
    public function getDisplayCity(): ?string
    {
        return $this->detected_city ?? $this->city ?? null;
    }

    /**
     * Retourne le nom du pays détecté ou renseigné
     */
    public function getDisplayCountry(): ?string
    {
        return $this->detected_country ?? $this->country ?? null;
    }

    /**
     * Retourne un résumé de la localisation pour affichage
     */
    public function getLocationLabel(): string
    {
        $city = $this->getDisplayCity();
        $country = $this->getDisplayCountry();

        if ($city && $country) {
            return "{$city}, {$country}";
        }

        return $city ?? $country ?? 'Position non détectée';
    }
}
