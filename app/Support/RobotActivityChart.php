<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

final class RobotActivityChart
{
    /** The journal is stored in UTC. The two edge slots together cover one hour. */
    public static function make(Builder $events, CarbonInterface $now, int $hits48h): array
    {
        $end = $now->toImmutable()->utc();
        $start = $end->subHours(24);
        $hour = HourlyActivityChart::hourKey($events);
        $hits = $events->whereNotIn('agent_key', RobotDistribution::EXCLUDED)
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw("$hour AS hour_key, SUM(hit_count) AS hits")
            ->groupBy('hour_key')->pluck('hits', 'hour_key');

        $chart = HourlyActivityChart::make($end, static fn ($slot) => [
            'count' => (int) $hits->get($slot->format('Y-m-d H'), 0),
        ]);
        $chart['previous'] = max(0, $hits48h - $chart['total']);
        $chart['version'] = hash('xxh3', json_encode([$chart['points'], $chart['previous']]));

        return $chart;
    }
}
