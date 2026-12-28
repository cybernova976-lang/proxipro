<?php

namespace App\Services;

use App\Models\UsageDailyMetric;
use Illuminate\Support\Carbon;

final class VisitedPages
{
    public const SPACES = [
        'all' => 'Ensemble du site',
        'site' => 'Prokejem',
        'tools' => 'Prokejem Outils',
        'pro' => 'Espace Pro',
    ];

    public function __construct(private UsageAnalytics $analytics) {}

    /** One source for the ranking, overview, daily chart and device breakdown. */
    public function between(Carbon $start, Carbon $end): array
    {
        $tools = ['index' => 'Accueil des outils'] + ToolUsage::pages();
        $counts = $days = [];
        $devices = array_fill_keys(UsageAnalytics::DEVICE_TYPES, 0);
        $totals = array_fill_keys(array_keys(self::SPACES), 0);
        $pwa = $demandStarts = 0;
        $metrics = UsageDailyMetric::query()
            ->whereBetween('metric_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('event_name', ['page_view', 'tool_view'])
            ->where('count', '>', 0)
            ->select(['metric_date', 'event_name', 'route_name', 'device_type', 'app_mode', 'count'])
            ->toBase()->cursor();

        foreach ($metrics as $metric) {
            $route = $metric->route_name;
            if ($metric->event_name === 'tool_view') {
                // Only the admin-filtered series. Combine all reset windows and entry channels.
                if (! str_starts_with($route, ToolUsage::METRIC_PREFIX)) {
                    continue;
                }
                $suffix = substr($route, strlen(ToolUsage::METRIC_PREFIX));
                $key = preg_replace('/^r\d+\./', '', explode('.via.', $suffix, 2)[0]);
                if (! isset($tools[$key])) {
                    continue;
                }
                $space = 'tools';
                $label = $tools[$key];
            } else {
                if (str_starts_with($route, 'admin.') || str_starts_with($route, 'tools.') || $route === 'quote-tool.landing') {
                    continue;
                }
                $space = str_starts_with($route, 'pro.') ? 'pro' : 'site';
                $label = $this->analytics->routeLabel($route);
                if ($route === 'demand.create') {
                    $demandStarts += (int) $metric->count;
                }
            }

            $count = (int) $metric->count;
            $day = $metric->metric_date;
            $counts[$space][$label] = ($counts[$space][$label] ?? 0) + $count;
            $totals[$space] += $count;
            $totals['all'] += $count;
            $days[$day]['views'] = ($days[$day]['views'] ?? 0) + $count;
            if (isset($devices[$metric->device_type])) {
                $devices[$metric->device_type] += $count;
            }
            if ($metric->app_mode === 'pwa') {
                $days[$day]['pwa'] = ($days[$day]['pwa'] ?? 0) + $count;
                $pwa += $count;
            }
        }

        $rows = [];
        foreach ($counts as $space => $pages) {
            foreach ($pages as $label => $count) {
                $rows[] = compact('space', 'label', 'count');
            }
        }

        return [
            'pages' => collect($rows)->sortBy([['count', 'desc'], ['label', 'asc'], ['space', 'asc']])->values(),
            'totals' => $totals,
            'devices' => collect($devices),
            'days' => $days,
            'pwa' => $pwa,
            'demand_starts' => $demandStarts,
        ];
    }
}
