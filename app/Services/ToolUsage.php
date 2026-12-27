<?php

namespace App\Services;

use App\Support\AutomatedTraffic;
use App\Support\ToolCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Only bounded dimensions are sent to UsageAnalytics. The last day seen
 * stays in the existing session, never in the counter table as a visitor ID.
 */
final class ToolUsage
{
    // Keep anonymous counters from before the exclusion out of the new report,
    // even on deployment day. A session crossing the change gets a fresh first view.
    public const METRIC_PREFIX = 'tools.audience.';
    private const RESET_KEY = 'tools_audience_reset_at';
    private const DAYS = 'tool_usage.audience.days';
    private const WINDOWS = 'tool_usage.audience.windows';
    private const SOURCE = 'tool_usage.audience.auth';
    private const MODE = 'tool_usage.audience.mode';
    private const ARRIVAL = 'tool_usage.audience.arrival';

    public const BROWSER = [
        'view' => 'Pages vues',
        'start' => 'Formulaires commencés',
        'blocked' => 'Validations bloquées à la saisie',
        'electronic' => 'Aides à la facturation électronique ouvertes',
        'file' => 'Sélections de fichier',
        'process' => 'Traitements ou modifications demandés',
        'ready' => 'Résultats de traitement prêts',
        'file_error' => 'Erreurs de traitement affichées',
        'size_met' => 'Copies sous la limite demandée',
        'size_miss' => 'Limites de taille non atteintes',
        'size_already' => 'Fichiers déjà dans la limite',
        'export' => 'Clics de téléchargement local',
        'search' => 'Recherches dans les outils',
        'calculate' => 'Utilisations du calculateur de TVA',
        'model' => 'Agrandissements de modèles',
        'open' => 'Clics vers un outil ou un guide',
    ];

    public const SERVER = [
        'submit' => 'Tentatives de création reçues',
        'invalid' => 'Formulaires refusés par le serveur',
        'draft' => 'Brouillons enregistrés',
        'free' => 'PDF émis depuis les générateurs',
        'preview' => 'Aperçus en attente de compte',
        'plans' => 'Consultations des abonnements après essai',
        'edit' => 'Réouvertures pour modification',
        'register_start' => 'Inscriptions demandées',
        'login_start' => 'Connexions demandées',
        'register' => 'Inscriptions finalisées',
        'login' => 'Connexions réussies hors inscription',
        'resume' => 'Documents repris après identification',
        'checkout' => 'Redirections vers le paiement',
        'cancel' => 'Retours après annulation du paiement',
        'checkout_error' => 'Erreurs d’ouverture du paiement',
        'download' => 'PDF servis, téléchargements répétés inclus',
        'tracked' => 'Documents ajoutés au suivi Pro',
    ];

    public static function pages(): array
    {
        return array_map(fn ($entry) => $entry['name'], ToolCatalog::PAGES)
            + ['landing' => 'Découvrir les devis et factures'];
    }

    public static function allowed(string $event): bool
    {
        return str_starts_with($event, 'tool_') && array_key_exists(substr($event, 5),
            self::BROWSER + self::SERVER + ['visitor' => true]);
    }

    // One boundary for all tools. Read it once per request, never from a
    // worker's long-lived cache. A view and its two session counters must agree.
    public static function lastReset(Request $request): int
    {
        if (! $request->attributes->has(self::RESET_KEY)) {
            $request->attributes->set(self::RESET_KEY, (int) DB::table('settings')
                ->where('key', self::RESET_KEY)->value('value'));
        }

        return $request->attributes->get(self::RESET_KEY);
    }

    public static function reset(int $expected): bool
    {
        $now = now();
        if ($expected >= $now->timestamp) {
            return false;
        }
        // Compare and swap: double submissions and stale tabs cannot move
        // the boundary again. No metrics or business records are rewritten.
        $values = ['value' => (string) $now->timestamp, 'updated_at' => $now];
        if (! $expected) {
            return DB::table('settings')->insertOrIgnore($values + [
                'key' => self::RESET_KEY, 'group' => 'analytics', 'created_at' => $now,
            ]) === 1;
        }

        return DB::table('settings')->where('key', self::RESET_KEY)
            ->where('value', (string) $expected)->update($values) === 1;
    }

    private static function eligible(Request $request): bool
    {
        if (! $request->hasSession() || UsageAnalytics::isInternal($request)) {
            return false;
        }
        return AutomatedTraffic::forRequest($request) === null;
    }

    public static function browser(Request $request, string $page, string $event, string $mode, ?string $origin = null): void
    {
        if (! isset(self::pages()[$page], self::BROWSER[$event]) || ! self::eligible($request)) {
            return;
        }
        $session = $request->session();
        if ($event === 'view') {
            try {
                $reset = self::lastReset($request);
            } catch (Throwable $e) {
                report($e);
                return;
            }
            // First touch across all tools. Internal links and refreshes must
            // not reattribute a session. A reporting reset starts a new window.
            if ($origin !== null && $session->get(self::ARRIVAL.'.window') !== $reset) {
                $session->put(self::ARRIVAL, [
                    'window' => $reset,
                    'origin' => $origin,
                    'country' => PrincipalDevices::country(PrincipalDevices::ip($request)) ?? 'ZZ',
                ]);
            }
            $today = today();
            foreach ([$page, 'all'] as $scope) {
                $key = self::DAYS.'.'.$scope;
                $previous = $session->get($key);
                $firstSinceReset = $reset && $session->get(self::WINDOWS.'.'.$scope) !== $reset;
                if ($previous === $today->toDateString() && ! $firstSinceReset) {
                    continue;
                }
                // A session belongs to a period once, on its first visit inside
                // the period. Keep the original gap for the combined report:
                // gap zero means it was already counted earlier on reset day.
                $gap = $previous ? min(90, (int) Carbon::parse($previous)->diffInDays($today)) : 90;
                $suffix = $firstSinceReset && $previous ? '.first' : '';
                self::increment($request, $scope.'.'.$gap.$suffix, 'visitor', $mode);
                $session->put($key, $today->toDateString());
                if ($firstSinceReset) {
                    $session->put(self::WINDOWS.'.'.$scope, $reset);
                }
            }
            $session->put(self::MODE, $mode);
        }
        self::increment($request, $page, $event, $mode);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget('tool_usage');
        UsageAnalytics::resolveGuestCounts($request, false);
        if ($request->user()) {
            DB::table('document_trials')->where('user_id', $request->user()->id)->update(['source' => null]);
        }
    }

    public static function attributable(Request $request, ?string $page): bool
    {
        return $page !== null && self::active($request, $page);
    }

    public static function subscription(Request $request, string $event): void
    {
        if (! $request->user() || ! self::eligible($request) || ! isset(self::SERVER[$event])) {
            return;
        }
        try {
            $page = DB::table('document_trials')
                ->where('user_id', $request->user()->id)
                ->where('started_at', '<=', now()->subDays(DocumentAccess::DAYS))->value('source');
            if ($page && isset(self::pages()[$page])) {
                self::increment($request, $page, $event, $request->session()->get(self::MODE, 'browser'));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function active(Request $request, string $page): bool
    {
        return isset(self::pages()[$page]) && self::eligible($request)
            && $request->session()->get(self::DAYS.'.'.$page) === today()->toDateString();
    }

    private static function increment(Request $request, string $key, string $event, string $mode): void
    {
        try {
            $reset = self::lastReset($request);
            $prefix = self::METRIC_PREFIX.($reset ? 'r'.$reset.'.' : '');
            $arrival = $request->session()->get(self::ARRIVAL);
            if (($arrival['window'] ?? null) === $reset) {
                $key .= '.via.'.$arrival['origin'];
                if ($event === 'visitor') {
                    $key .= '.'.$arrival['country'];
                }
            }
            app(UsageAnalytics::class)->record('tool_'.$event, $prefix.$key,
                (string) $request->attributes->get('device_type', 'desktop'), $mode, request: $request);
        } catch (Throwable $e) {
            // Business actions must still succeed if counters are unavailable.
            report($e);
        }
    }

    public static function document(Request $request, string $kind, string $event): void
    {
        $document = $request->route('document');
        $page = $document instanceof \App\Models\ToolDocument
            ? $document->toolKey() : ToolCatalog::documentPage($kind, $request->input('tool_page'));
        if (isset(self::SERVER[$event]) && self::active($request, $page)) {
            self::increment($request, $page, $event, $request->session()->get(self::MODE, 'browser'));
        }
    }

    public static function beginAuth(Request $request, string $page, string $action): void
    {
        $request->session()->forget(self::SOURCE);
        if (! in_array($action, ['login', 'register'], true) || ! self::active($request, $page)) {
            return;
        }
        $request->session()->put(self::SOURCE, $page);
        self::increment($request, $page, $action.'_start', $request->session()->get(self::MODE, 'browser'));
    }

    public static function finishAuth(Request $request, bool $signup, bool $resumed): void
    {
        $page = $request->session()->pull(self::SOURCE);
        if (! $request->user() || ! is_string($page) || ! self::active($request, $page)) {
            return;
        }
        $mode = $request->session()->get(self::MODE, 'browser');
        self::increment($request, $page, $signup ? 'register' : 'login', $mode);
        if ($resumed) {
            self::increment($request, $page, 'resume', $mode);
        }
    }
}
