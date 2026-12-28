<?php

namespace App\Services;

use App\Models\CampaignDailyMetric;
use App\Models\UsageDailyMetric;
use App\Support\MemberPage;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class UsageAnalytics
{
    public const EXCLUSION_COOKIE = 'pk_skip_audience';
    public const DAILY_VISITOR = 'daily_visitor';
    private const GUEST_COUNTS = 'audience_guest_counts';

    public static function browserPrivacy(Request $request): bool
    {
        return $request->header('DNT') === '1' || $request->header('Sec-GPC') === '1';
    }

    /** A signed-in member takes precedence on a shared browser. */
    public static function isInternal(Request $request): bool
    {
        // These signals can only opt out of statistics. They never confer
        // permissions or bypass security, account or download controls.
        if (self::browserPrivacy($request)
            || $request->header('X-Prokejem-Test') === '1'
            || preg_match('~\b(?:Codex|OpenAI-Codex|Puppeteer|Selenium|Cypress|WebDriver|Playwright|HeadlessChrome|Prokejem-Deployment)\b~i', (string) $request->userAgent())) {
            return true;
        }
        $user = $request->user();

        return $user ? $user->isAdmin() : $request->cookie(self::EXCLUSION_COOKIE) === '1';
    }

    /** A single opt-out flag, with no account or device ID. */
    public static function pauseGuestMeasurement(Request $request): void
    {
        Cookie::queue(self::EXCLUSION_COOKIE, '1', 180 * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax');
    }

    /** Bounded subtotals in the existing guest session, with no visitor ID. */
    public static function rememberGuestIncrement(Request $request, string $bucket): void
    {
        if (! $request->hasSession() || $request->user()) {
            return;
        }
        $counts = $request->session()->get(self::GUEST_COUNTS, []);
        if (isset($counts[$bucket]) || count($counts) < 128) {
            $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
            $request->session()->put(self::GUEST_COUNTS, $counts);
        }
    }

    /**
     * Undo only this session's guest increments when an administrator
     * identifies themselves. Never infer ownership from a shared network.
     */
    public static function resolveGuestCounts(Request $request, bool $admin): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $counts = $request->session()->pull(self::GUEST_COUNTS, []);
        if (! $admin || ! $counts) {
            return;
        }
        try {
            ksort($counts);
            DB::transaction(static function () use ($counts) {
                foreach ($counts as $bucket => $amount) {
                    if (str_starts_with($bucket, 'campaign:')) {
                        CampaignDailyMetric::query()->whereKey((int) substr($bucket, 9))
                            ->whereIn('event_name', [CampaignTracker::VISIT, SearchVisibility::EVENT])->where('count', '>=', $amount)
                            ->decrement('count', $amount);
                        continue;
                    }
                    $dimensions = array_combine(['metric_date', 'event_name', 'route_name', 'device_type', 'app_mode'], explode('|', $bucket));
                    UsageDailyMetric::query()->where($dimensions)->where('count', '>=', $amount)
                        ->decrement('count', $amount);
                }
            });
        } catch (Throwable $exception) {
            // A reporting failure must never affect sign-in.
            report($exception);
        }
    }

    public const EVENTS = [
        'page_view',
        'session_start',
        'pwa_install',
        'push_enabled',
        'demand_step_view',
        'demand_validation_error',
        'demand_auth_redirect',
        'demand_draft_resumed',
        // Parcours guidé « Publier sans écrire » (40 caractères au plus : usage_daily_metrics.event_name).
        'demand_guided_step_view',
        'demand_answer_unknown',
        'demand_photo_added',
        'demand_photo_rejected',
        'demand_tts_used',
        'demand_detail_added',
        'demand_share_click',
        'demand_published_guided',
        'demand_published_free',
        'demand_duplicate_redirect',
        // Zone « Quel est votre problème ? » de l'accueil client : jamais le texte tapé.
        'feed_situation_click',
        'feed_search_submit',
        'feed_search_suggestion',
        'feed_search_no_match',
    ];

    /** Événements comptés par le serveur seulement : le navigateur ne peut pas les déclarer. */
    public const SERVER_EVENTS = [
        'session_start',
        'demand_published_guided',
        'demand_published_free',
        'demand_duplicate_redirect',
    ];

    public const DEVICE_TYPES = ['mobile', 'tablet', 'desktop'];

    public const APP_MODES = ['browser', 'pwa'];

    /**
     * Enregistre uniquement un compteur agrégé. Aucun identifiant de compte,
     * adresse IP, user-agent, contenu ou paramètre d'URL n'est conservé.
     */
    public function record(
        string $eventName,
        ?string $routeName = null,
        string $deviceType = 'desktop',
        string $appMode = 'browser',
        ?CarbonInterface $date = null,
        ?Request $request = null
    ): void {
        if (! in_array($eventName, self::EVENTS, true) && ! ToolUsage::allowed($eventName)) {
            return;
        }

        $this->pruneExpiredMetricsOncePerDay();

        $metricDate = ($date ?? now())->toDateString();
        $routeName = $this->normalizeRouteName($routeName);
        $deviceType = in_array($deviceType, self::DEVICE_TYPES, true) ? $deviceType : 'desktop';
        $appMode = in_array($appMode, self::APP_MODES, true) ? $appMode : 'browser';
        $dimensions = [
            'metric_date' => $metricDate,
            'event_name' => $eventName,
            'route_name' => $routeName,
            'device_type' => $deviceType,
            'app_mode' => $appMode,
        ];

        $this->increment($dimensions, $request);

        // Both page beacons have already passed the same privacy, admin and bot
        // filters. A change of section, mode or sign-in must not add another visit.
        if (in_array($eventName, ['page_view', 'tool_view'], true) && $request?->hasSession()
            && $request->session()->get('usage_analytics.visitor_day') !== $metricDate) {
            $dimensions['event_name'] = self::DAILY_VISITOR;
            $dimensions['route_name'] = 'all';
            $this->increment($dimensions, $request);
            $request->session()->put('usage_analytics.visitor_day', $metricDate);
        }
    }

    private function increment(array $dimensions, ?Request $request): void
    {
        $now = now();
        UsageDailyMetric::query()->insertOrIgnore([
            ...$dimensions,
            'count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $recorded = UsageDailyMetric::query()
            ->where($dimensions)
            ->increment('count', 1, ['updated_at' => $now]);
        if ($recorded && $request) {
            self::rememberGuestIncrement($request, implode('|', $dimensions));
        }
    }

    public function pruneBefore(CarbonInterface $cutoff): int
    {
        return UsageDailyMetric::query()
            ->where('metric_date', '<', $cutoff->toDateString())
            ->delete();
    }

    public function routeLabel(string $routeName): string
    {
        // Never render arbitrary metric keys, paths or query strings in the report.
        static $labels;
        $labels ??= [
            'homepage' => 'Accueil public',
            'feed' => 'Fil des annonces',
            'ads.index' => 'Liste des annonces',
            'ads.show' => 'Détail d’une annonce',
            'ads.create' => 'Publication d’une annonce',
            'messages.index' => 'Messagerie',
            'messages.show' => 'Conversation',
            'profile.show' => 'Profil personnel',
            'profile.public' => 'Profil public',
            'settings.index' => 'Paramètres',
            'login' => 'Connexion',
            'register' => 'Inscription',
            'home' => 'Accueil du compte',
            'billing.index' => 'Facturation du compte',
            'boost.after-creation' => 'Mise en avant après publication',
            'demand.matching' => 'Prestataires pour une demande',
            'feed.mockup' => 'Aperçu du fil des annonces',
            'feed.professionals' => 'Prestataires du fil des annonces',
            'password.request' => 'Mot de passe oublié',
            'password.reset' => 'Nouveau mot de passe',
            'password.sms.show' => 'Réinitialisation par SMS',
            'points.dashboard' => 'Solde de points',
            'pro.account-status' => 'État du compte professionnel',
            'pro.dashboard' => 'Espace professionnel',
            'pro.analytics' => 'Statistiques professionnelles',
            'pro.einvoices.orientation' => 'Facturation électronique · Choix du circuit',
            'pro.einvoices.partner.index' => 'Facturation électronique · Espace entreprise',
            'pro.einvoices.simulator' => 'Simulateur de facturation électronique',
            'pro.invoices.show' => 'Détail d’une facture',
            'pro.profile' => 'Profil professionnel',
            'pro.quotes.show' => 'Détail d’un devis',
            'pro.report' => 'Rapport d’activité',
            'pro.share-kit' => 'Kit de partage',
            'pro.subscription' => 'Abonnement professionnel',
            'proposals.compare' => 'Comparaison des propositions',
            'service-provider.mes-services' => 'Mes services',
            'verification.code.show' => 'Code de vérification',
            'verification.index' => 'Vérification du compte',
            'other' => 'Autres pages',
        ] + MemberPage::labels();

        return $labels[$routeName] ?? 'Autres pages';
    }

    private function normalizeRouteName(?string $routeName): string
    {
        $routeName = trim((string) $routeName);

        if ($routeName === '' || ! preg_match('/^[a-zA-Z0-9_.-]+$/', $routeName)) {
            return 'other';
        }

        return Str::limit($routeName, 100, '');
    }

    private function pruneExpiredMetricsOncePerDay(): void
    {
        $cacheKey = 'usage_analytics.retention:'.today()->toDateString();

        try {
            if (! Cache::add($cacheKey, true, now()->addDay())) {
                return;
            }

            $this->pruneBefore(today()->subMonthsNoOverflow(25));
        } catch (Throwable $exception) {
            Cache::forget($cacheKey);
            report($exception);
        }
    }
}
