<?php

namespace App\Support;

use App\Services\CloudflareIncidentJournal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class BlockedRequestChart
{
    public static function make(CarbonInterface $now, ?IncidentSlot $selection = null): array
    {
        // The application journal only contains closed minutes. Use the same [start, end) at both layers.
        $cutoff = $now->toImmutable()->utc()->startOfMinute();
        $end = $selection?->until ?? $cutoff;
        $start = $selection?->from ?? $end->subDay();
        $minute = intdiv($end->timestamp, 60);
        $local = DB::table('security_traffic_minutes')->whereBetween('minute', [intdiv($start->timestamp, 60), $minute - 1])
            ->selectRaw('minute - (minute % 60) AS hour_key, SUM(blocked) AS hits, COUNT(*) AS coverage,
                SUM(CASE WHEN partial THEN 1 ELSE 0 END) AS gaps')
            ->groupBy('hour_key')->get()->keyBy('hour_key');

        // Only terminal blocks. A browser challenge can be followed by a request to Prokejem.
        $requests = CloudflareIncidentJournal::readings($cutoff, blocksOnly: true)
            ->where('credited', 1)->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end);
        $hour = HourlyActivityChart::hourKey($requests);
        $cloud = $requests->selectRaw("$hour AS hour_key, COUNT(*) AS hits, SUM(legacy) AS old_hits")
            ->groupBy('hour_key')->get()->keyBy('hour_key');
        $sync = DB::table('security_cloudflare_sync')->find(1);
        $through = $sync?->through ? CarbonImmutable::parse($sync->through, 'UTC') : null;
        $incomplete = $sync?->incomplete_until && CarbonImmutable::parse($sync->incomplete_until, 'UTC')->gt($now);
        $cloudState = match (true) {
            ! CloudflareIncidentJournal::configured() => $sync?->imported_at ? 'Import manuel uniquement' : 'Synchronisation non configurée',
            (bool) $sync?->error => 'Échec de la dernière synchronisation',
            ! $through => 'Premier relevé en attente',
            $through->lt($cutoff->subMinutes(17)) => 'Synchronisation en retard',
            $incomplete => 'Collecte partielle',
            default => null,
        };

        $chart = HourlyActivityChart::make($end, static function ($slot, $from, $until) use ($local, $cloud, $through, $incomplete) {
            $row = $local->get(intdiv($slot->timestamp, 60));
            $edge = $cloud->get($slot->format('Y-m-d H'));
            $prokejem = $row ? (int) $row->hits : null;
            $cloudflare = $edge || $through?->gt($from) ? (int) ($edge->hits ?? 0) : null;
            $count = (int) $prokejem + (int) $cloudflare;
            $partial = ! $row || $row->gaps || $row->coverage < ($until->timestamp - $from->timestamp) / 60
                || ! $through || $through->lt($until) || $incomplete;

            return compact('count', 'prokejem', 'cloudflare', 'partial') + ['url' => IncidentSlot::link($from, $until)];
        }, exclusiveEnd: true, since: $start);

        $chart += [
            'prokejem' => $local->isNotEmpty() ? (int) $local->sum('hits') : null,
            'cloudflare' => $cloud->isNotEmpty() || $through?->gt($start) ? (int) $cloud->sum('hits') : null,
            'coverage' => $local->sum('coverage'),
            'gaps' => $local->sum('gaps'),
            'cloudState' => $cloudState,
            'through' => $through?->timezone('Indian/Mayotte')->format('d/m à H:i'),
            'legacy' => $cloud->sum('old_hits') > 0,
        ];
        $chart['version'] = hash('xxh3', json_encode($chart));

        return $chart;
    }
}
