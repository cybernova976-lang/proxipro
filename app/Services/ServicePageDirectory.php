<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\User;
use App\Support\ServicePageCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Ce que les pages « Services » ont réellement à montrer : les prestataires
 * publics et les offres publiques d'un métier, et les villes où ils se trouvent.
 *
 * Aucun chiffre n'est estimé ici : une page sans prestataire ni offre le dit,
 * et n'est pas proposée aux moteurs de recherche.
 */
class ServicePageDirectory
{
    public const MAX_PROVIDERS = 24;

    public const MAX_OFFERS = 12;

    /** Garde-fou : au-delà, la liste par ville devra passer par une colonne dédiée. */
    private const SCAN_LIMIT = 500;

    /**
     * Prestataires publics qui déclarent l'un de ces métiers, profils vérifiés d'abord.
     *
     * @param  list<string>  $trades
     */
    public function providers(array $trades, ?string $citySlug = null, int $limit = self::MAX_PROVIDERS): Collection
    {
        if ($trades === []) {
            return collect();
        }

        $providers = $this->providerQuery($trades)
            ->orderByDesc('users.identity_verified')
            ->orderByDesc('users.updated_at')
            ->limit(self::SCAN_LIMIT)
            ->get();

        if ($citySlug !== null) {
            $providers = $providers->filter(fn (User $user) => ServicePageCatalog::citySlug($user->city) === $citySlug);
        }

        return $providers->take($limit)->values();
    }

    /**
     * Offres de service publiques et en cours pour l'un de ces métiers.
     *
     * @param  list<string>  $trades
     */
    public function offers(array $trades, ?string $citySlug = null, int $limit = self::MAX_OFFERS): Collection
    {
        if ($trades === []) {
            return collect();
        }

        $offers = $this->offerQuery($trades)
            ->with('user:id,name,avatar')
            ->latest('ads.created_at')
            ->limit(self::SCAN_LIMIT)
            ->get();

        if ($citySlug !== null) {
            $offers = $offers->filter(fn (Ad $ad) => ServicePageCatalog::citySlug($ad->city ?: $ad->location) === $citySlug);
        }

        return $offers->take($limit)->values();
    }

    /**
     * Villes où ce métier a au moins un prestataire ou une offre.
     *
     * @return array<string, string> adresse de la ville => nom affiché
     */
    public function cities(string $trade): array
    {
        return $this->supply([$trade])[$trade] ?? [];
    }

    /**
     * Métiers qui ont quelqu'un à montrer, avec leurs villes.
     * Un métier présent avec un tableau vide a des prestataires, mais aucune
     * ville exploitable.
     *
     * @param  list<string>|null  $trades  null : tous les métiers
     * @return array<string, array<string, string>> métier => [adresse de la ville => nom affiché]
     */
    public function supply(?array $trades = null): array
    {
        $supply = [];
        $wanted = $trades === null ? null : array_flip($trades);

        $add = function (?string $trade, ?string $city) use (&$supply, $wanted): void {
            $trade = trim((string) $trade);
            if ($trade === '' || ($wanted !== null && ! isset($wanted[$trade]))) {
                return;
            }

            $supply[$trade] ??= [];
            $slug = ServicePageCatalog::citySlug($city);
            if ($slug !== null && ! isset($supply[$trade][$slug])) {
                $supply[$trade][$slug] = Str::squish((string) $city);
            }
        };

        $this->providerQuery($trades)
            ->select(['users.id', 'users.profession', 'users.city'])
            ->limit(self::SCAN_LIMIT * 10)
            ->get()
            ->each(function (User $user) use ($add): void {
                $add($user->profession, $user->city);
                foreach ($user->services as $service) {
                    $add($service->subcategory, $user->city);
                }
            });

        $this->offerQuery($trades)
            ->select(['ads.id', 'ads.category', 'ads.city', 'ads.location'])
            ->limit(self::SCAN_LIMIT * 10)
            ->get()
            ->each(fn (Ad $ad) => $add($ad->category, $ad->city ?: $ad->location));

        foreach ($supply as &$cities) {
            asort($cities, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $supply;
    }

    /**
     * Membres qui proposent des services et dont le profil est public.
     * Les comptes internes ou de test n'apparaissent jamais.
     *
     * @param  list<string>|null  $trades
     */
    private function providerQuery(?array $trades): Builder
    {
        $query = User::withoutInvisibleAdmins()
            ->where('users.is_active', true)
            ->where('users.profile_public', true)
            ->where(fn (Builder $query) => $query
                ->where('users.user_type', 'professionnel')
                ->orWhere('users.is_service_provider', true))
            ->with(['services' => fn ($services) => $services->where('is_active', true)]);

        $hiddenIds = Ad::hiddenAuthorIds();
        if ($hiddenIds !== []) {
            $query->whereNotIn('users.id', $hiddenIds);
        }

        if ($trades !== null) {
            $query->where(fn (Builder $query) => $query
                ->whereIn('users.profession', $trades)
                ->orWhereHas('services', fn (Builder $services) => $services
                    ->where('is_active', true)
                    ->whereIn('subcategory', $trades)));
        }

        return $query;
    }

    /** @param  list<string>|null  $trades */
    private function offerQuery(?array $trades): Builder
    {
        $query = Ad::marketplaceActive()
            ->excludingHiddenAuthors()
            ->where('ads.visibility', 'public')
            ->where('ads.service_type', 'offre')
            ->whereHas('user', fn (Builder $user) => $user->where('is_active', true));

        if ($trades !== null) {
            $query->whereIn('ads.category', $trades);
        }

        return $query;
    }
}
