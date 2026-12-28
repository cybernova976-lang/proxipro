<?php

namespace App\Support;

use App\Services\CloudflareIncidentJournal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class BlockedRequestChart
{
    public static function make(CarbonInterface $now): array
    {
        // The application journal only contains closed minutes. Use the same [start, end) at both layers.
        $end = $now->toImmutable()->utc()->startOfMinute();
        $start = $end->subDay();
        $minute = intdiv($end->timestamp, 60);
        $local = DB::table('security_traffic_minutes')->whereBetween('minute', [$minute - 1440, $minute - 1])
            ->selectRaw('minute - (minute % 60) AS hour_key, SUM(blocked) AS hits, COUNT(*) AS coverage,
                SUM(CASE WHEN partial THEN 1 ELSE 0 END) AS gaps')
            ->groupBy('hour_key')->get()->keyBy('hour_key');

        // Only terminal blocks. A browser challenge can be followed by a request to Prokejem.
        $requests = DB::table('security_cloudflare_events')->where('action', 'block')
            ->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end)
            ->groupByRaw('COALESCE(request_key, fingerprint)')
            ->selectRaw('MIN(occurred_at) AS occurred_at, COUNT(*) - COUNT(request_key) AS legacy_rows');
        $hour = HourlyActivityChart::hourKey($requests);
        $cloud = DB::query()->fromSub($requests, 'blocks')
            ->selectRaw("$hour AS hour_key, COUNT(*) AS hits, SUM(legacy_rows) AS legacy")
            ->groupBy('hour_key')->get()->keyBy('hour_key');
        $sync = DB::table('security_cloudflare_sync')->find(1);
        $through = $sync?->through ? CarbonImmutable::parse($sync->through, 'UTC') : null;
        $incomplete = $sync?->incomplete_until && CarbonImmutable::parse($sync->incomplete_until, 'UTC')->gt($now);
        $cloudState = match (true) {
            ! CloudflareIncidentJournal::configured() => $sync?->imported_at ? 'Import manuel uniquement' : 'Synchronisation non configurée',
            (bool) $sync?->error => 'Échec de la dernière synchronisation',
            ! $through => 'Premier relevé en attente',
            $through->lt($end->subMinutes(17)) => 'Synchronisation en retard',
            $incomplete => 'Collecte partielle',
            default => null,
        };

        $chart = HourlyActivityChart::make($end, static function ($slot, $from, $until) use ($local, $cloud, $through) {
            $row = $local->get(intdiv($slot->timestamp, 60));
            $edge = $cloud->get($slot->format('Y-m-d H'));
            $prokejem = $row ? (int) $row->hits : null;
            $cloudflare = $edge || $through?->gt($from) ? (int) ($edge->hits ?? 0) : null;
            $count = (int) $prokejem + (int) $cloudflare;
            $partial = ! $row || $row->gaps || $row->coverage < ($until->timestamp - $from->timestamp) / 60
                || ! $through || $through->lt($until);

            return compact('count', 'prokejem', 'cloudflare', 'partial');
        }, exclusiveEnd: true);

        $chart += [
            'prokejem' => $local->isNotEmpty() ? (int) $local->sum('hits') : null,
            'cloudflare' => $cloud->isNotEmpty() || $through?->gt($start) ? (int) $cloud->sum('hits') : null,
            'coverage' => $local->sum('coverage'),
            'gaps' => $local->sum('gaps'),
            'cloudState' => $cloudState,
            'through' => $through?->timezone('Indian/Mayotte')->format('d/m à H:i'),
            'legacy' => $cloud->sum('legacy') > 0,
        ];
        $chart['version'] = hash('xxh3', json_encode($chart));

        return $chart;
    }
}
