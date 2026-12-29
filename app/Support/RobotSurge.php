<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use SplQueue;

final class RobotSurge
{
    public const KIND = 'unknown_robots';
    public const TITLE = 'Hausse des passages de robots non identifiés';
    public const COOLDOWN_MINUTES = 360;
    public const FLOORS = [10 => 20, 60 => 30];
    public const FACTOR = 3;

    /** Keep a fixed reference for the local day. Exclude the hour before midnight
     * so a single burst across midnight never increases its own threshold. */
    public static function limits(CarbonInterface $date): array
    {
        $end = $date->toImmutable()->timezone(RobotHistory::ZONE)->startOfDay()->utc()->subHour();
        $sample = DB::table('robot_hourly_counts')->where('hour_utc', '>=', $end->subDays(7))
            ->where('hour_utc', '<', $end)->selectRaw('COUNT(*) AS hours, AVG(unknown_hits) AS average')->first();
        $limits = self::FLOORS;
        if ($sample->hours >= 24) {
            foreach ($limits as $minutes => $floor) {
                $limits[$minutes] = max($floor, (int) ceil($sample->average * self::FACTOR * $minutes / 60));
            }
        }

        return $limits;
    }

    /** Count repeated hits, even if they belong to the same journal row. The
     * dispatcher may look back across its checkpoint but must not replay old alerts. */
    public static function latest(CarbonInterface $now, ?CarbonInterface $since = null): ?array
    {
        $end = $now->toImmutable()->utc();
        $start = $end->subHours(48);
        if ($since) {
            $start = $start->max($since->toImmutable()->utc()->subHour());
        }
        $rows = DB::table('account_security_events')->where('agent_key', 'other')
            ->whereRaw("COALESCE(origin_state, '') <> 'mismatch'")
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('occurred_at, SUM(hit_count) AS hits')
            ->groupBy('occurred_at')->orderBy('occurred_at')->cursor();

        $windows = [];
        foreach (self::FLOORS as $minutes => $floor) {
            $windows[$minutes] = new SplQueue();
        }
        $totals = array_fill_keys(array_keys(self::FLOORS), 0);
        $nextDay = 0;
        $sinceTimestamp = $since?->getTimestamp() ?? 0;
        $latest = null;
        foreach ($rows as $row) {
            $time = strtotime($row->occurred_at.' UTC');
            foreach (self::FLOORS as $minutes => $floor) {
                $window = $windows[$minutes];
                $window->enqueue([$time, (int) $row->hits]);
                $totals[$minutes] += $row->hits;
                while ($window->bottom()[0] <= $time - 60 * $minutes) {
                    $totals[$minutes] -= $window->dequeue()[1];
                }
                if ($totals[$minutes] < $floor || $time < $sinceTimestamp) {
                    continue;
                }
                if ($time >= $nextDay) {
                    $day = CarbonImmutable::createFromTimestamp($time, RobotHistory::ZONE);
                    $reference = self::limits($day);
                    $nextDay = $day->startOfDay()->addDay()->getTimestamp();
                }
                if ($totals[$minutes] >= $reference[$minutes] && ($latest['time'] ?? null) !== $time) {
                    $latest = [
                        'title' => self::TITLE, 'time' => $time, 'limit' => $reference[$minutes],
                        'hits' => $totals[$minutes], 'minutes' => $minutes, 'agent' => 'other',
                        'account' => null, 'action' => 'exploration', 'method' => null,
                    ];
                }
            }
        }

        return $latest;
    }
}
