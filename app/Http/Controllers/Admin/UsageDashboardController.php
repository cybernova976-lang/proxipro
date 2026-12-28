<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ad;
use App\Models\Message;
use App\Models\ServiceOrder;
use App\Models\ServiceProposal;
use App\Models\UsageDailyMetric;
use App\Models\User;
use App\Services\UsageAnalytics;
use App\Services\VisitedPages;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class UsageDashboardController extends Controller
{
    public function __invoke(Request $request, VisitedPages $visitedPages)
    {
        $today = today();
        $earliest = $today->copy()->subMonthsNoOverflow(25);
        $preset = $request->query('period');
        $dateError = null;
        if ($preset === 'custom') {
            $dates = Validator::make($request->query(), [
                'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$earliest->toDateString()],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
            ]);
            if ($dates->fails()) {
                $dateError = 'Choisissez des dates dans l’ordre, entre le '.$earliest->format('d/m/Y').' et aujourd’hui. Les 30 derniers jours sont affichés.';
                $preset = '30';
            }
        }

        if ($preset === 'custom') {
            $start = Carbon::parse($dates->validated()['from'])->startOfDay();
            $end = Carbon::parse($dates->validated()['to'])->startOfDay();
        } else {
            $preset = in_array($preset, ['1', 'yesterday', '7', '30', '90'], true) ? $preset : '30';
            $end = $preset === 'yesterday' ? $today->copy()->subDay() : $today;
            $start = $end->copy()->subDays(max(0, (int) $preset - 1));
        }
        $period = (int) $start->diffInDays($end) + 1;
        $spaces = VisitedPages::SPACES;
        $space = $request->query('space');
        $space = is_string($space) && isset($spaces[$space]) ? $space : 'all';
        $report = $visitedPages->between($start, $end);
        $totals = $report['totals'];
        $pages = $space === 'all' ? $report['pages'] : $report['pages']->where('space', $space)->values();
        $deviceBreakdown = $report['devices'];
        $dailyViews = $report['days'];

        $metrics = UsageDailyMetric::query()
            ->whereBetween('metric_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('event_name', array_diff(UsageAnalytics::EVENTS, ['page_view']))
            ->get(['metric_date', 'event_name', 'route_name', 'device_type', 'count']);

        $sumEvent = fn (string $eventName): int => (int) $metrics
            ->where('event_name', $eventName)
            ->sum('count');

        $pageViews = $totals['all'];
        $sessions = $sumEvent('session_start');
        $pwaPageViews = $report['pwa'];

        $periodStart = $start->copy()->startOfDay();
        $periodEnd = $end->copy()->endOfDay();
        $demandStarts = $report['demand_starts'];
        $periodDemands = Ad::query()
            ->serviceListings()->excludingHiddenAuthors()
            ->where('service_type', 'demande')
            ->where('visibility', 'public')
            ->whereIn('status', ['active', 'inactive', 'expired', 'completed'])
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->pluck('created_at', 'id');
        $firstProposalDates = $periodDemands->isEmpty()
            ? collect()
            : ServiceProposal::query()
                ->join('ads', 'ads.id', '=', 'service_proposals.ad_id')
                ->whereColumn('service_proposals.provider_id', '<>', 'ads.user_id')
                ->whereColumn('service_proposals.created_at', '>=', 'ads.created_at')
                ->whereIn('ad_id', $periodDemands->keys())
                ->select('ad_id', DB::raw('MIN(service_proposals.created_at) as first_proposal_at'))
                ->groupBy('ad_id')
                ->get();
        $firstProposalMinutes = $firstProposalDates
            ->map(function (ServiceProposal $proposal) use ($periodDemands) {
                $publishedAt = $periodDemands->get($proposal->ad_id);

                return $publishedAt
                    ? Carbon::parse($publishedAt)->diffInMinutes(Carbon::parse($proposal->first_proposal_at))
                    : null;
            })
            ->filter(fn ($minutes) => $minutes !== null);

        // Même fenêtre d'observation pour tous, y compris les demandes restées sans réponse.
        $cutoff = now()->subHours(24);
        $matureDemands = $periodDemands->filter(fn ($date) => Carbon::parse($date)->lte($cutoff));
        $answeredWithinDay = $firstProposalDates->filter(function ($proposal) use ($matureDemands) {
            $start = $matureDemands->get($proposal->ad_id);

            return $start && Carbon::parse($proposal->first_proposal_at)->lte(Carbon::parse($start)->addHours(24));
        })->count();

        $summary = [
            'demands_observed_24h' => $matureDemands->count(),
            'demands_answered_24h' => $answeredWithinDay,
            'demand_proposal_rate_24h' => $matureDemands->isNotEmpty()
                ? round(100 * $answeredWithinDay / $matureDemands->count(), 1)
                : null,
            'page_views' => $pageViews,
            'sessions' => $sessions,
            'pwa_page_views' => $pwaPageViews,
            'pwa_share' => $pageViews > 0 ? round(($pwaPageViews / $pageViews) * 100, 1) : 0,
            'pwa_installs' => $sumEvent('pwa_install'),
            'push_activations' => $sumEvent('push_enabled'),
            'push_devices' => DB::table('push_subscriptions')->count(),
            'push_users' => DB::table('push_subscriptions')->distinct()->count('subscribable_id'),
            'demand_starts' => $demandStarts,
            'demand_publications' => $periodDemands->count(),
            'demand_completion_rate' => $demandStarts > 0
                ? round(($periodDemands->count() / $demandStarts) * 100, 1)
                : null,
            'demands_with_proposal' => $firstProposalDates->count(),
            'demand_proposal_rate' => $periodDemands->isNotEmpty()
                ? round(($firstProposalDates->count() / $periodDemands->count()) * 100, 1)
                : null,
            'median_first_proposal_minutes' => $firstProposalMinutes->isNotEmpty()
                ? (int) round($firstProposalMinutes->median())
                : null,
            'demand_auth_redirects' => $sumEvent('demand_auth_redirect'),
            'demand_draft_resumes' => $sumEvent('demand_draft_resumed'),
        ];

        $stepLabels = [
            1 => 'Service',
            2 => 'Lieu et date',
            3 => 'Détails',
            4 => 'Budget',
            5 => 'Vérification',
        ];
        $demandJourney = collect($stepLabels)->map(function (string $label, int $step) use ($metrics) {
            $contextPrefix = 'demand.step.'.$step.'.';
            $views = $metrics
                ->where('event_name', 'demand_step_view')
                ->filter(fn (UsageDailyMetric $metric) => str_starts_with($metric->route_name, $contextPrefix));
            $errors = $metrics
                ->where('event_name', 'demand_validation_error')
                ->filter(fn (UsageDailyMetric $metric) => str_starts_with($metric->route_name, $contextPrefix));

            return [
                'step' => $step,
                'label' => $label,
                'views' => (int) $views->sum('count'),
                'guest_views' => (int) $views->where('route_name', $contextPrefix.'guest')->sum('count'),
                'member_views' => (int) $views->where('route_name', $contextPrefix.'member')->sum('count'),
                'errors' => (int) $errors->sum('count'),
            ];
        })->values();

        $demandJourney = $demandJourney->map(function (array $row, int $index) use ($demandJourney) {
            $nextViews = (int) ($demandJourney->get($index + 1)['views'] ?? 0);
            $row['next_rate'] = $row['views'] > 0 && $index < 4
                ? round(($nextViews / $row['views']) * 100, 1)
                : null;

            return $row;
        });

        // Parcours guidé : simples sommes mesurées, sans pourcentage.
        $guidedJourney = collect([
            'demand_guided_step_view' => 'Parcours guidé : étapes vues',
            'demand_answer_unknown' => 'Réponses "Je ne sais pas"',
            'demand_photo_added' => 'Photos ajoutées',
            'demand_photo_rejected' => 'Photos refusées',
            'demand_tts_used' => 'Lectures à voix haute',
            'demand_detail_added' => 'Détails ajoutés',
            'demand_share_click' => 'Partages',
            'demand_published_guided' => 'Demandes guidées publiées',
            'demand_published_free' => 'Demandes libres publiées',
            'demand_duplicate_redirect' => 'Doublons redirigés',
        ])->map(fn (string $label, string $eventName) => [
            'event' => $eventName,
            'label' => $label,
            'count' => $sumEvent($eventName),
        ])->values();

        $demandJourneyDevices = collect(UsageAnalytics::DEVICE_TYPES)->mapWithKeys(fn (string $deviceType) => [
            $deviceType => (int) $metrics
                ->where('event_name', 'demand_step_view')
                ->where('device_type', $deviceType)
                ->sum('count'),
        ]);

        $dailyGroups = $metrics->groupBy(fn (UsageDailyMetric $metric) => $metric->metric_date->toDateString());
        $dailyUsage = collect(range(0, $period - 1))->map(function (int $offset) use ($start, $dailyGroups, $dailyViews) {
            $date = $start->copy()->addDays($offset);
            $dayMetrics = $dailyGroups->get($date->toDateString(), collect());

            return [
                'date' => $date,
                'page_views' => $dailyViews[$date->toDateString()]['views'] ?? 0,
                'sessions' => (int) $dayMetrics->where('event_name', 'session_start')->sum('count'),
                'pwa_views' => $dailyViews[$date->toDateString()]['pwa'] ?? 0,
            ];
        });

        $businessStats = [
            'registrations' => User::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count(),
            'ads' => Ad::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count(),
            'messages' => Message::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count(),
            'proposals' => ServiceProposal::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count(),
            'orders' => ServiceOrder::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count(),
            'paid_orders' => ServiceOrder::query()
                ->whereBetween('paid_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
                ->whereIn('payment_status', [ServiceOrder::PAYMENT_PAID, ServiceOrder::PAYMENT_RELEASED])
                ->count(),
        ];

        return view('admin.usage', compact(
            'period',
            'start',
            'end',
            'summary',
            'dailyUsage',
            'preset',
            'dateError',
            'earliest',
            'today',
            'spaces',
            'space',
            'totals',
            'pages',
            'deviceBreakdown',
            'demandJourney',
            'demandJourneyDevices',
            'guidedJourney',
            'businessStats'
        ));
    }
}
