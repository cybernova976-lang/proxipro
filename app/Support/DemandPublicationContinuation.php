<?php

namespace App\Support;

use App\Models\Ad;
use App\Models\ToolDocument;
use App\Models\User;
use App\Services\ToolUsage;
use Illuminate\Http\Request;

class DemandPublicationContinuation
{
    public const SESSION_KEY = 'publication.resume_demand';

    public const PROVIDER_SESSION_KEY = 'publication.resume_provider';

    public const AD_SESSION_KEY = 'publication.contact_ad';

    public const PROFILE_SESSION_KEY = 'publication.contact_profile';

    /** Situation du parcours guidé à reprendre après la connexion (clé du catalogue uniquement). */
    public const SITUATION_SESSION_KEY = 'publication.resume_situation';

    /** Après la connexion, ouvrir « Mes compétences » (lien d'un e-mail adressé à un prestataire). */
    public const SKILLS_SESSION_KEY = 'publication.resume_skills';

    public static function remember(Request $request): void
    {
        $trial = $request->routeIs('login') && ! $request->has('continue')
            && $request->session()->get('url.intended') === route('pro.trial.index');
        if ($trial || in_array($request->query('continue'), ['demand', 'provider', 'ad', 'profile', 'skills', 'documents', 'pdf-form', 'pdf-editor', 'e-invoicing'], true)) {
            $request->session()->forget([ToolDocument::RESUME, ToolDocument::SIGNUP]);
            $request->session()->forget([self::SESSION_KEY, self::PROVIDER_SESSION_KEY, self::AD_SESSION_KEY, self::PROFILE_SESSION_KEY, self::SITUATION_SESSION_KEY, self::SKILLS_SESSION_KEY]);
        }

        $page = $request->query('continue') === 'documents' ? 'landing' : $request->query('from_tool');
        if (! $request->user() && is_string($page)) {
            ToolUsage::beginAuth($request, $page, $request->route()->getName());
        }
        if ($trial) {
            $request->session()->forget('url.intended');
            $request->session()->put(ToolDocument::RESUME, 'invoice-trial');
        } elseif ($request->query('continue') === 'e-invoicing') {
            $request->session()->put(ToolDocument::RESUME, 'e-invoicing');
        } elseif (in_array($request->query('continue'), ['pdf-form', 'pdf-editor'], true)) {
            $request->session()->put(ToolDocument::RESUME, $request->query('continue'));
        } elseif ($request->query('continue') === 'documents') {
            $request->session()->put(ToolDocument::RESUME, 'dashboard');
        } elseif ($request->query('continue') === 'demand') {
            $request->session()->forget(self::PROVIDER_SESSION_KEY);
            $request->session()->put(self::SESSION_KEY, true);

            $situation = self::validSituation($request->query('situation'));
            if ($situation !== null) {
                $request->session()->put(self::SITUATION_SESSION_KEY, $situation);
            }
        } elseif ($request->query('continue') === 'provider') {
            $request->session()->forget(self::SESSION_KEY);
            $request->session()->put(self::PROVIDER_SESSION_KEY, true);
        } elseif ($request->query('continue') === 'ad') {
            $id = filter_var($request->query('ad'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id && self::accessibleAd($id)) {
                $request->session()->put(self::AD_SESSION_KEY, $id);
            }
        } elseif ($request->query('continue') === 'profile') {
            $id = filter_var($request->query('profile'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id && self::accessibleProfile($id)) {
                $request->session()->put(self::PROFILE_SESSION_KEY, $id);
            }
        } elseif ($request->query('continue') === 'skills') {
            $request->session()->put(self::SKILLS_SESSION_KEY, true);
        }
    }

    private static function accessibleProfile(int $id): bool
    {
        return User::withoutInvisibleAdmins()->whereKey($id)->where('is_active', true)
            ->where('profile_public', true)->whereNotIn('id', Ad::hiddenAuthorIds())->exists();
    }

    public static function pendingAd(Request $request): ?Ad
    {
        $id = $request->session()->get(self::AD_SESSION_KEY);

        return is_int($id) ? self::accessibleAd($id) : null;
    }

    private static function accessibleAd(int $id): ?Ad
    {
        return Ad::marketplaceActive()->excludingHiddenAuthors()
            ->where('visibility', 'public')
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->select(['id', 'title'])
            ->find($id);
    }

    /** Clé de situation acceptée seulement si elle a le bon format et existe dans le catalogue actif. */
    public static function validSituation(mixed $key): ?string
    {
        if (! is_string($key) || preg_match(ServiceSituationCatalog::KEY_PATTERN, $key) !== 1) {
            return null;
        }

        return app(ServiceSituationCatalog::class)->find($key) !== null ? $key : null;
    }

    public static function destination(Request $request, bool $signup = false): string
    {
        $resumeProvider = $request->session()->pull(self::PROVIDER_SESSION_KEY, false);
        $resumeDemand = $request->session()->pull(self::SESSION_KEY, false);
        $adId = $request->session()->pull(self::AD_SESSION_KEY);
        $profileId = $request->session()->pull(self::PROFILE_SESSION_KEY);
        $situation = $request->session()->pull(self::SITUATION_SESSION_KEY);
        $resumeSkills = $request->session()->pull(self::SKILLS_SESSION_KEY, false);

        // Destinations fixes : les paramètres ne peuvent pas fournir une URL de retour.
        $documentId = $request->session()->pull(ToolDocument::RESUME);
        $request->session()->forget(ToolDocument::SIGNUP);
        $document = is_string($documentId) && \Illuminate\Support\Str::isUuid($documentId);
        $destination = $document ? ToolDocument::resume($request, $documentId) : null;
        ToolUsage::finishAuth($request, $signup, $destination !== null || $documentId === 'e-invoicing');
        if ($documentId === 'invoice-trial') {
            return route('pro.trial.index');
        }
        if ($documentId === 'e-invoicing') {
            return route('pro.einvoices.partner.index');
        }
        if (in_array($documentId, ['pdf-form', 'pdf-editor'], true)) {
            return route('tools.'.$documentId);
        }
        if ($documentId === 'dashboard' || $document) {
            return $destination ?? route('pro.dashboard');
        }

        if ($resumeProvider) {
            return route('service-provider.start');
        }

        if ($resumeDemand) {
            $situation = self::validSituation($situation);

            return $situation !== null
                ? route('demand.create', ['resume' => 1, 'situation' => $situation])
                : route('demand.create', ['resume' => 1]);
        }

        if (is_int($adId) && self::accessibleAd($adId)) {
            return route('ads.show', $adId).'#ad-contact-author';
        }

        if (is_int($profileId) && $profileId !== $request->user()?->id && self::accessibleProfile($profileId)) {
            return route('profile.public', ['id' => $profileId, 'contact' => 1]).'#profile-contact';
        }

        if ($resumeSkills) {
            return route('service-provider.mes-services');
        }

        return route('feed');
    }
}
