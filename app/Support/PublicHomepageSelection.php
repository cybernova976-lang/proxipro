<?php

namespace App\Support;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Rules for the public showcase, without changing members' profiles or ads.
 * A supplied photo or logo is required; its presence does not verify identity.
 */
final class PublicHomepageSelection
{
    public const MAX_ADS_PER_TYPE = 2;

    private const AD_CANDIDATES_PER_TYPE = 40;

    public const MAX_FEATURED_PROVIDERS = 4;

    public static function showcaseAds(): Collection
    {
        $publications = new Collection;
        foreach (['offre', 'demande'] as $type) {
            $publications = $publications->merge(self::adsForType($type));
        }

        return $publications->sortByDesc('created_at')->values();
    }

    private static function adsForType(string $type): Collection
    {
        $now = now();
        $query = Ad::marketplaceActive()
            ->serviceListings()
            ->excludingHiddenAuthors()
            ->where('visibility', 'public')
            ->where('service_type', $type)
            ->where('created_at', '<=', $now)
            ->whereHas('user', fn (Builder $query) => $query->where('is_active', true))
            ->where(fn (Builder $query) => $query
                ->whereRaw("TRIM(COALESCE(city, '')) <> ''")
                ->orWhereRaw("TRIM(COALESCE(location, '')) <> ''"));

        self::requireTextLength($query, 'title', 8);
        self::requireTextLength($query, 'description', 30);

        return $query
            ->with('user:id,name,avatar,identity_verified')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::AD_CANDIDATES_PER_TYPE)
            ->get()
            ->reject(fn (Ad $ad) => self::hasExplicitTypeConflict($ad))
            ->take(self::MAX_ADS_PER_TYPE)
            ->values();
    }

    public static function featuredProviders(): Builder
    {
        $query = User::withoutInvisibleAdmins()
            ->where('is_active', true)
            ->where('profile_public', true)
            ->where(fn (Builder $query) => $query
                ->where('user_type', 'professionnel')
                ->orWhere('account_type', 'professionnel')
                ->orWhere('is_service_provider', true));

        foreach (['profession', 'city', 'avatar'] as $column) {
            $query->whereRaw("TRIM(COALESCE(users.{$column}, '')) <> ''");
        }

        // Comptes internes ou de test : jamais mis en avant sur l'accueil public.
        $hiddenIds = Ad::hiddenAuthorIds();
        if ($hiddenIds !== []) {
            $query->whereNotIn('users.id', $hiddenIds);
        }

        self::requireTextLength($query, 'users.bio', 40);

        $offers = fn (Builder $ads) => $ads->marketplaceActive()->serviceListings()
            ->where('visibility', 'public')->where('service_type', 'offre');
        $work = fn ($photos) => $photos->whereRaw("TRIM(COALESCE(photo_path, '')) <> ''");

        return $query
            ->where(fn (Builder $query) => $query
                ->whereHas('ads', $offers)
                ->orWhereHas('professionalRealizations', $work))
            ->with(['professionalRealizations' => fn ($photos) => $work($photos)->limit(1)])
            ->withCount([
                'ads as active_ads_count' => $offers,
                'professionalRealizations as work_count' => $work,
                'verifiedReviewsReceived as verified_reviews_count',
            ])
            ->withAvg('verifiedReviewsReceived as verified_reviews_avg', 'rating')
            ->orderByRaw('CASE WHEN identity_verified OR is_verified THEN 0 ELSE 1 END')
            ->orderByDesc('verified_reviews_count')
            ->orderByDesc('work_count')
            ->orderByDesc('active_ads_count')
            ->orderBy('id')
            ->limit(self::MAX_FEATURED_PROVIDERS);
    }

    private static function requireTextLength(Builder $query, string $column, int $minimum): void
    {
        // SQLite LENGTH counts characters; the other supported engines use CHAR_LENGTH.
        $function = $query->getConnection()->getDriverName() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH';
        $query->whereRaw("{$function}(TRIM(COALESCE({$column}, ''))) >= ?", [$minimum]);
    }

    /**
     * Keep explicit title or description/type contradictions off the homepage only.
     * This is not semantic moderation: it neither proves consistency nor
     * changes the declared type or the publication's visibility elsewhere.
     */
    private static function hasExplicitTypeConflict(Ad $ad): bool
    {
        $title = Str::ascii(Str::lower(trim($ad->title)));
        $title = preg_replace('/\s+/', ' ', $title);
        $requestLanguage = preg_match('/\b(?:cherche|recherche|besoin)\b/', $title) === 1;
        $availabilityLanguage = preg_match('/\bdisponibles?\b/', $title) === 1;
        $proposalLanguage = preg_match('/\b(?:mes|nos) services\b|\b(?:je|nous)(?: vous)? (?:propose|proposons)\b/', $title) === 1;
        $description = Str::ascii(Str::lower(strip_tags($ad->description)));
        $description = preg_replace('/\s+/', ' ', trim(str_replace(["'", '’'], ' ', $description)));
        $descriptionStartsWithRequest = preg_match('/^(?:(?:bonjour|bonsoir)[ ,.!]*)?(?:(?:je|nous) (?:cherche|recherche|cherchons|recherchons)|(?:j ai|nous avons) (?:besoin|une fuite|un probleme|une panne|un souci))\b/', $description) === 1;
        $descriptionStartsWithProposal = preg_match('/^(?:(?:bonjour|bonsoir)[ ,.!]*)?(?:(?:je|nous)(?: vous)? (?:propose|proposons) (?:mes|nos) services|(?:je|nous) (?:realise|realisons) (?:tous? )?(?:vos |les )?travaux|(?:j intervien[st]|nous intervenons) dans)\b/', $description) === 1;

        if ($ad->service_type === 'demande') {
            return (($availabilityLanguage || $proposalLanguage) && ! $requestLanguage) || $descriptionStartsWithProposal;
        }

        $startsWithRequest = preg_match('/^(?:(?:je|nous) )?(?:cherche|recherche|besoin)\b/', $title) === 1;

        return ($startsWithRequest && ! $proposalLanguage) || $descriptionStartsWithRequest;
    }
}
