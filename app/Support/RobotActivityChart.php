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
        $hour = match ($events->getConnection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m-%d %H', occurred_at)",
            'pgsql' => "to_char(occurred_at, 'YYYY-MM-DD HH24')",
            default => "DATE_FORMAT(occurred_at, '%Y-%m-%d %H')",
        };
        $hits = $events->whereNotIn('agent_key', RobotDistribution::EXCLUDED)
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw("$hour AS hour_key, SUM(hit_count) AS hits")
            ->groupBy('hour_key')->pluck('hits', 'hour_key');

        $points = [];
        $peak = 0;
        $total = 0;
        for ($slot = $start->startOfHour(); $slot <= $end; $slot = $slot->addHour()) {
            $local = $slot->timezone('Indian/Mayotte');
            $from = $slot->max($start)->timezone('Indian/Mayotte');
            $until = $slot->addHour()->min($end)->timezone('Indian/Mayotte');
            $count = (int) $hits->get($slot->format('Y-m-d H'), 0);
            $total += $count;
            if ($count >= ($points[$peak]['count'] ?? 0)) {
                $peak = count($points);
            }
            $points[] = [
                'count' => $count,
                'hour' => $local->format('H'),
                'date' => $local->format('d/m'),
                'range' => $from->format('H:i').' – '.$until->format('H:i'),
            ];
        }

        $previous = max(0, $hits48h - $total);
        $version = hash('xxh3', json_encode([$points, $previous]));

        return compact('points', 'peak', 'total', 'previous', 'version');
    }
}
