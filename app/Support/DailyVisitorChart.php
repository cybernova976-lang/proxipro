<?php

namespace App\Support;

use App\Services\UsageAnalytics;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class DailyVisitorChart
{
    /** Two Monday–Sunday views sharing the previous week. Daily counters use UTC. */
    public static function make(CarbonInterface $now): array
    {
        $today = $now->toImmutable()->utc()->startOfDay()->locale('fr');
        $start = $today->startOfWeek(CarbonInterface::MONDAY)->subWeeks(2);
        $metrics = DB::table('usage_daily_metrics');
        // The first shared day can include visits before deployment. From the
        // next midnight onwards the shared counter covers both sections.
        $firstShared = (clone $metrics)->where('event_name', UsageAnalytics::DAILY_VISITOR)->min('metric_date');
        $events = [UsageAnalytics::DAILY_VISITOR];
        if (! $firstShared || $firstShared >= $start->toDateString()) {
            $events = [...$events, 'session_start', 'tool_visitor'];
        }
        $rows = $metrics->whereBetween('metric_date', [$start->toDateString(), $today->toDateString()])
            ->whereIn('event_name', $events)
            ->groupBy('metric_date', 'event_name', 'route_name')
            ->selectRaw('metric_date, event_name, route_name, SUM(count) AS hits')->get();
        $totals = [];
        foreach ($rows as $row) {
            // Only the all-tools counter, across all reset windows. Gap zero
            // is a session already counted on the day of a report reset.
            if ($row->event_name === 'tool_visitor'
                && ! preg_match('/^tools\.audience\.(?:r\d+\.)?all\.[1-9]\d*(?:\.first)?(?:\.via\..+)?$/D', $row->route_name)) {
                continue;
            }
            $sum = $totals[$row->metric_date][$row->event_name] ?? 0;
            $totals[$row->metric_date][$row->event_name] = $sum + (int) $row->hits;
        }

        $weeks = [];
        for ($i = 0; $i < 3; $i++) {
            $monday = $start->addWeeks($i);
            $sunday = $monday->addDays(6);
            $days = [];
            $peak = 0;
            for ($offset = 0; $offset < 7; $offset++) {
                $date = $monday->addDays($offset);
                $iso = $date->toDateString();
                $counts = $totals[$iso] ?? [];
                $site = $counts['session_start'] ?? 0;
                $tools = $counts['tool_visitor'] ?? 0;
                $low = $high = $counts[UsageAnalytics::DAILY_VISITOR] ?? 0;
                $legacy = ! $firstShared || $iso <= $firstShared;
                $future = $date > $today;
                $current = $date->equalTo($today);
                $missing = $legacy && ! $counts && $date < $today;
                if ($legacy) {
                    // Aggregates alone cannot tell which sessions visited both.
                    $low = max($low, $site, $tools);
                    $high = max($low, $site + $tools);
                }
                $peak = max($peak, $high);
                $value = $high > $low ? $low.'–'.$high : (string) $low;
                $description = match (true) {
                    $future => 'À venir',
                    $missing => 'Données indisponibles',
                    $high > $low => "Entre $low et $high visiteurs · Site et Espace Pro $site · Outils $tools",
                    default => $high.($high > 1 ? ' visiteurs' : ' visiteur'),
                };
                $days[] = [
                    'iso' => $iso, 'weekday' => ucfirst($date->isoFormat('ddd')),
                    'number' => $date->format('d'), 'current' => $current,
                    'future' => $future, 'missing' => $missing, 'low' => $low, 'high' => $high,
                    'display' => $future ? '·' : ($missing ? '—' : $value),
                    'detail' => ucfirst($date->isoFormat('dddd D MMMM YYYY')).' · '.$description.($current ? ' · En cours' : ''),
                ];
            }
            $weeks[] = [
                'label' => $monday->isoFormat($monday->month === $sunday->month ? 'D' : 'D MMM')
                    .' – '.$sunday->isoFormat('D MMM YYYY'),
                'days' => $days, 'peak' => $peak,
            ];
        }

        return ['weeks' => $weeks, 'version' => hash('xxh3', json_encode($weeks, JSON_THROW_ON_ERROR))];
    }
}
