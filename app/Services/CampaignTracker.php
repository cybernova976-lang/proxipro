<?php

namespace App\Services;

use App\Models\CampaignDailyMetric;
use App\Models\User;
use App\Support\AutomatedTraffic;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mesure ce que rapporte une campagne de publicité.
 *
 * Un lien d'annonce porte des marques (« utm_source », « utm_campaign »…). Elles
 * sont retenues pour la durée de la visite, puis comptées quand le visiteur
 * s'inscrit ou publie une demande. Seuls des compteurs par jour sont conservés :
 * aucun compte, aucune adresse IP, aucun identifiant de clic n'est enregistré.
 */
class CampaignTracker
{
    public const SESSION_KEY = 'campaign_origin';

    public const VISIT = 'visit';

    public const SIGNUP_CLIENT = 'signup_client';

    public const SIGNUP_PROVIDER = 'signup_provider';

    public const DEMAND_PUBLISHED = 'demand_published';

    public const EVENTS = [self::VISIT, self::SIGNUP_CLIENT, self::SIGNUP_PROVIDER, self::DEMAND_PUBLISHED];

    /** Longueurs des colonnes de campaign_daily_metrics. */
    private const LIMITS = ['source' => 40, 'medium' => 40, 'campaign' => 60, 'term' => 60];

    /**
     * Retient la campagne portée par l'adresse d'arrivée et compte la visite,
     * une seule fois par visite et par campagne.
     */
    public function capture(Request $request): void
    {
        if (! $request->isMethod('GET') || ! $request->hasSession()) {
            return;
        }

        $origin = $this->originFromRequest($request);
        if ($origin === null || $this->isRobot($request) || UsageAnalytics::isInternal($request)) {
            return;
        }

        // Recharger la page d'arrivée ne compte pas une seconde visite.
        if ($request->session()->get(self::SESSION_KEY) === $origin) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $origin);
        $this->record(self::VISIT, $request);
    }

    /** Compte l'inscription d'un membre arrivé par une campagne. */
    public function recordSignup(User $user, Request $request): void
    {
        $isProvider = $user->account_type === 'professionnel' || (bool) $user->is_service_provider;

        $this->record($isProvider ? self::SIGNUP_PROVIDER : self::SIGNUP_CLIENT, $request);
    }

    /**
     * Ajoute un à un compteur, si la visite vient d'une campagne. Une panne de
     * mesure ne doit jamais bloquer une inscription ou une publication.
     */
    public function record(string $event, Request $request, ?CarbonInterface $date = null): void
    {
        if (! in_array($event, self::EVENTS, true) || ! $request->hasSession()) {
            return;
        }

        $origin = $request->session()->get(self::SESSION_KEY);
        if (! is_array($origin) || ($origin['source'] ?? '') === '' || UsageAnalytics::isInternal($request)
            || AutomatedTraffic::forRequest($request)) {
            return;
        }

        $this->increment($request, $origin, $event, $date);
    }

    /**
     * The same aggregate counters support a separate, bounded referral report.
     * Never replace the marketing attribution of a visitor with a referral.
     */
    public function captureReferral(Request $request): void
    {
        if (! $request->isMethod('GET') || ! $request->hasSession() || $request->session()->has('visibility_counted')
            || $request->ajax() || $request->prefetch() || UsageAnalytics::isInternal($request)) {
            return;
        }
        $dimensions = SearchVisibility::referral($request);
        if ($dimensions && ! $this->isRobot($request) && $this->increment($request, $dimensions, SearchVisibility::EVENT)) {
            $request->session()->put('visibility_counted', true);
        }
    }

    private function increment(Request $request, array $origin, string $event, ?CarbonInterface $date = null): bool
    {
        try {
            $now = now();
            $dimensions = [
                'metric_date' => ($date ?? $now)->toDateString(),
                'event_name' => $event,
                'source' => (string) $origin['source'],
                'medium' => (string) ($origin['medium'] ?? ''),
                'campaign' => (string) ($origin['campaign'] ?? ''),
                'term' => (string) ($origin['term'] ?? ''),
            ];

            CampaignDailyMetric::query()->insertOrIgnore([...$dimensions, 'count' => 0, 'created_at' => $now, 'updated_at' => $now]);
            $counter = CampaignDailyMetric::query()->where($dimensions);
            $recorded = (clone $counter)->increment('count', 1, ['updated_at' => $now]);
            if ($recorded && in_array($event, [self::VISIT, SearchVisibility::EVENT], true) && ! $request->user()) {
                // Only the aggregate bucket number, never a click or account ID.
                UsageAnalytics::rememberGuestIncrement($request, 'campaign:'.$counter->value('id'));
            }

            return (bool) $recorded;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Résultats par campagne sur une période, la plus fréquentée en premier.
     *
     * @return Collection<int, array{source: string, medium: string, campaign: string, term: string, visits: int, signup_clients: int, signup_providers: int, demands: int}>
     */
    public function report(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return CampaignDailyMetric::query()
            ->whereIn('event_name', self::EVENTS)
            ->where('count', '>', 0)
            ->whereDate('metric_date', '>=', $start->toDateString())
            ->whereDate('metric_date', '<=', $end->toDateString())
            ->get()
            ->groupBy(fn (CampaignDailyMetric $row) => implode('|', [$row->source, $row->medium, $row->campaign, $row->term]))
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $count = fn (string $event) => (int) $rows->where('event_name', $event)->sum('count');

                return [
                    'source' => $first->source,
                    'medium' => $first->medium,
                    'campaign' => $first->campaign,
                    'term' => $first->term,
                    'visits' => $count(self::VISIT),
                    'signup_clients' => $count(self::SIGNUP_CLIENT),
                    'signup_providers' => $count(self::SIGNUP_PROVIDER),
                    'demands' => $count(self::DEMAND_PUBLISHED),
                ];
            })
            ->sortByDesc('visits')
            ->values();
    }

    /** Ajoute les marques de campagne à une adresse de Prokejem, pour la coller dans une annonce. */
    public function taggedUrl(string $url, string $source, string $medium, string $campaign, ?string $term = null): string
    {
        $query = array_filter([
            'utm_source' => $this->clean($source, 'source'),
            'utm_medium' => $this->clean($medium, 'medium'),
            'utm_campaign' => $this->clean($campaign, 'campaign'),
        ], fn (string $value) => $value !== '');

        $tagged = $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);

        // « {keyword} » est remplacé par Google Ads au moment du clic : il doit rester tel quel.
        return $term !== null ? $tagged.'&utm_term='.$term : $tagged;
    }

    /** @return array{source: string, medium: string, campaign: string, term: string}|null */
    private function originFromRequest(Request $request): ?array
    {
        $source = $this->clean($request->query('utm_source'), 'source');
        $medium = $this->clean($request->query('utm_medium'), 'medium');

        // Sans marque explicite, l'identifiant de clic dit au moins d'où vient le visiteur.
        // Il n'est jamais conservé : seule sa présence est lue.
        if ($source === '' && $request->filled('gclid')) {
            [$source, $medium] = ['google', 'cpc'];
        } elseif ($source === '' && $request->filled('fbclid')) {
            [$source, $medium] = ['facebook', 'social'];
        }

        if ($source === '') {
            return null;
        }

        return [
            'source' => $source,
            'medium' => $medium,
            'campaign' => $this->clean($request->query('utm_campaign'), 'campaign'),
            'term' => $this->clean($request->query('utm_term'), 'term'),
        ];
    }

    /** Réduit une marque à des lettres, chiffres et tirets : rien de ce qu'un visiteur taperait n'est gardé tel quel. */
    private function clean(mixed $value, string $dimension): string
    {
        if (! is_string($value)) {
            return '';
        }

        $value = (string) preg_replace('/[^a-z0-9_.]+/', '-', Str::lower(Str::ascii($value)));

        return trim(Str::limit(trim($value, '-'), self::LIMITS[$dimension], ''), '-');
    }

    private function isRobot(Request $request): bool
    {
        return ! $request->userAgent() || AutomatedTraffic::forRequest($request) !== null;
    }
}
