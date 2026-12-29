<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

final class HourlyActivityChart
{
    public static function hourKey(Builder $events): string
    {
        return match ($events->getConnection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m-%d %H', occurred_at)",
            'pgsql' => "to_char(occurred_at, 'YYYY-MM-DD HH24')",
            default => "DATE_FORMAT(occurred_at, '%Y-%m-%d %H')",
        };
    }

    /** Keep UTC buckets aligned with the two partial hours displayed in Mayotte. */
    public static function make(CarbonInterface $now, callable $values, bool $exclusiveEnd = false, ?CarbonInterface $since = null): array
    {
        $end = $now->toImmutable()->utc();
        $start = $since?->toImmutable()->utc() ?? $end->subHours(24);
        $points = [];
        $peak = $total = 0;
        for ($slot = $start->startOfHour(); $slot <= $end; $slot = $slot->addHour()) {
            if ($exclusiveEnd && $slot->equalTo($end)) {
                break;
            }
            $from = $slot->max($start);
            $until = $slot->addHour()->min($end);
            $local = $slot->timezone('Indian/Mayotte');
            $point = $values($slot, $from, $until);
            $total += $point['count'];
            if ($point['count'] >= ($points[$peak]['count'] ?? 0)) {
                $peak = count($points);
            }
            $points[] = $point + [
                'hour' => $local->format('H'),
                'date' => $local->format('d/m'),
                'range' => $from->timezone('Indian/Mayotte')->format('H:i').' – '.$until->timezone('Indian/Mayotte')->format('H:i'),
            ];
        }

        return compact('points', 'peak', 'total');
    }
}
