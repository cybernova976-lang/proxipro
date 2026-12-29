<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** UTC hours keep the retention boundary independent of the admin's display timezone. */
final class RobotHistory
{
    public const ZONE = 'Indian/Mayotte';
    public const DAYS = 90;
    public const PERIOD = 30;

    private const ZERO = ['named' => 0, 'verified' => 0, 'unknown' => 0, 'mismatch' => 0];

    /** Only aggregate hours fully covered by the rolling 48-hour source. */
    public static function archive(CarbonInterface $now): int
    {
        $end = $now->toImmutable()->utc()->startOfHour();
        $start = $end->subHours(47);
        $hours = self::counts($start, $end->subSecond());
        $rows = [];
        for ($slot = $start; $slot < $end; $slot = $slot->addHour()) {
            $key = $slot->toDateTimeString();
            $hits = $hours[$key] ?? self::ZERO;
            $rows[] = [
                'hour_utc' => $key, 'named_hits' => $hits['named'], 'verified_hits' => $hits['verified'],
                'unknown_hits' => $hits['unknown'], 'mismatch_hits' => $hits['mismatch'],
            ];
        }

        // Recompute absolute values so restarts, late commits and retries cannot double count.
        DB::transaction(function () use ($rows, $now) {
            DB::table('robot_hourly_counts')->upsert($rows, ['hour_utc']);
            DB::table('robot_hourly_counts')->where('hour_utc', '<', self::start($now))->delete();
        });

        return count($rows);
    }

    private static function start(CarbonInterface $now): CarbonInterface
    {
        return $now->toImmutable()->timezone(self::ZONE)->startOfDay()->subDays(self::DAYS - 1)->utc();
    }

    private static function counts(CarbonInterface $from, CarbonInterface $through): array
    {
        $events = DB::table('account_security_events')->whereBetween('occurred_at', [$from, $through])
            ->whereNotIn('agent_key', RobotDistribution::EXCLUDED);
        $hour = HourlyActivityChart::hourKey($events);
        $rows = $events->selectRaw("$hour AS bucket, SUM(hit_count) AS hits")
            ->selectRaw("SUM(CASE WHEN origin_state = 'mismatch' THEN hit_count ELSE 0 END) AS disputed")
            ->selectRaw("SUM(CASE WHEN agent_key = 'other' AND COALESCE(origin_state, '') <> 'mismatch' THEN hit_count ELSE 0 END) AS unidentified")
            ->selectRaw("SUM(CASE WHEN origin_state = 'verified' AND agent_key <> 'other' THEN hit_count ELSE 0 END) AS verified")
            ->groupBy('bucket')->get();

        $hours = [];
        foreach ($rows as $row) {
            // Verified networks form a subset of named robots, never a fourth stack.
            $hours[$row->bucket.':00:00'] = [
                'named' => (int) $row->hits - $row->unidentified - $row->disputed,
                'verified' => (int) $row->verified,
                'unknown' => (int) $row->unidentified,
                'mismatch' => (int) $row->disputed,
            ];
        }

        return $hours;
    }

    public static function make(CarbonInterface $now, ?array $surge = null): array
    {
        $now = $now->toImmutable()->utc();
        $start = self::start($now);
        $current = $now->startOfHour();
        $days = [];
        $add = static function (string $hour, array $hits) use (&$days): void {
            $date = CarbonImmutable::parse($hour, 'UTC')->timezone(self::ZONE)->toDateString();
            $days[$date] ??= self::ZERO + ['hours' => 0];
            $days[$date]['hours']++;
            foreach ($hits as $key => $count) {
                $days[$date][$key] += $count;
            }
        };

        // Read only aggregates from the archive. Fill the unarchived tail (including
        // the current hour) from the journal, never zero-fill a gap older than 48 h.
        $rows = DB::table('robot_hourly_counts')->where('hour_utc', '>=', $start)
            ->where('hour_utc', '<', $current)->orderBy('hour_utc')->get();
        $tail = $current->subHours(47);
        foreach ($rows as $row) {
            $add($row->hour_utc, [
                'named' => (int) $row->named_hits, 'verified' => (int) $row->verified_hits,
                'unknown' => (int) $row->unknown_hits, 'mismatch' => (int) $row->mismatch_hits,
            ]);
        }
        if ($rows->isNotEmpty()) {
            $tail = $tail->max(CarbonImmutable::parse($rows->last()->hour_utc, 'UTC')->addHour());
        }
        $live = self::counts($tail, $now);
        for ($hour = $tail; $hour <= $current; $hour = $hour->addHour()) {
            $key = $hour->toDateTimeString();
            $add($key, $live[$key] ?? self::ZERO);
        }

        $today = $now->timezone(self::ZONE)->startOfDay()->locale('fr');
        $first = array_key_first($days);
        $firstHour = $rows->isEmpty() ? $tail : CarbonImmutable::parse($rows->first()->hour_utc, 'UTC');
        $periods = [];
        for ($offset = 0; $offset < self::DAYS; $offset += self::PERIOD) {
            $end = $today->subDays($offset);
            if ($end->toDateString() < $first) {
                break;
            }
            $columns = [];
            $totals = self::ZERO;
            $peak = $partial = $missing = 0;
            for ($day = $end->subDays(self::PERIOD - 1); $day <= $end; $day = $day->addDay()) {
                $iso = $day->toDateString();
                if ($iso < $first) {
                    continue;
                }
                $counts = $days[$iso] ?? self::ZERO + ['hours' => 0];
                $currentDay = $day->equalTo($today);
                $state = match (true) {
                    !$counts['hours'] => 'Indisponible',
                    $counts['hours'] < ($currentDay ? $now->timezone(self::ZONE)->hour + 1 : 24) => 'Partiel',
                    $currentDay => 'En cours',
                    default => '',
                };
                $partial += (int) ($state === 'Partiel');
                $missing += (int) ($state === 'Indisponible');
                foreach ($totals as $key => $value) {
                    $totals[$key] += $counts[$key];
                }
                $total = $counts['named'] + $counts['unknown'] + $counts['mismatch'];
                $peak = max($peak, $total);
                $columns[] = $counts + [
                    'iso' => $iso, 'short' => $day->format('d/m'),
                    'date' => ucfirst($day->isoFormat('dddd D MMMM YYYY')), 'state' => $state,
                    'total' => $total, 'today' => $currentDay,
                ];
            }
            $totals['total'] = $totals['named'] + $totals['unknown'] + $totals['mismatch'];
            $periods[] = compact('columns', 'totals', 'peak', 'partial', 'missing') + [
                'range' => $columns[0]['short'].' – '.$end->format('d/m/Y'),
                'firstHour' => $columns[0]['iso'] === $first && $columns[0]['state'] === 'Partiel'
                    ? $firstHour->timezone(self::ZONE)->format('d/m à H:i') : null,
                'shorterThanJournal' => $offset === 0 && $firstHour > $now->subHours(48),
            ];
        }

        $limits = RobotSurge::limits($now);
        $archived = $rows->isNotEmpty() && CarbonImmutable::parse($rows->last()->hour_utc, 'UTC') >= $current->subHours(2);
        $chart = compact('periods', 'limits', 'surge', 'archived');

        return $chart + ['version' => hash('xxh3', json_encode($chart, JSON_THROW_ON_ERROR))];
    }
}
