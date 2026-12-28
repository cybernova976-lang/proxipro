<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SecurityIncidentReport
{
    // One primary reason per network source. Keep its counters and review boundary intact.
    private const REASON = "CASE
        WHEN protected_ok > 0 THEN 'protected'
        WHEN errors > 0 AND severity = 4 THEN 'errors'
        WHEN escalated > 0 THEN 'escalated'
        WHEN probes > 0 THEN 'probes'
        WHEN auth_limits > 0 THEN 'auth'
        WHEN blocked > 0 THEN 'traffic'
        ELSE 'server' END";

    private const DETAIL_SIZE = 5;

    public const FILTERS = [
        'etat' => ['nullable', 'string', 'in:ouverts,examines'],
        'origine' => ['nullable', 'string', 'in:prokejem,cloudflare'],
        'groupe' => ['nullable', 'string', 'max:75', 'regex:/^[a-z-]+$/D'],
        'detail_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        'incident_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
    ];

    public function build(Request $request): array
    {
        $selection = $request->only(array_keys(self::FILTERS));
        $filter = $selection['etat'] ?? null;
        $origin = $selection['origine'] ?? null;
        $now = intdiv(now()->timestamp, 60);
        $week = $now - 10080;
        $report = DB::table('security_traffic_minutes')->whereBetween('minute', [$week, $now - 1])
            ->selectRaw('COUNT(*) AS coverage, MIN(minute) AS first_minute, MAX(minute) AS latest,
                SUM(probes) AS probes, SUM(blocked) AS blocked, SUM(escalated) AS escalated,
                SUM(errors) AS errors, SUM(refusals) AS refusals, SUM(devices) AS devices,
                SUM(omitted) AS omitted, SUM(CASE WHEN partial THEN 1 ELSE 0 END) AS partial_minutes')
            ->first();
        // Threshold alerts have no source identifier. Never assign them to a new source.
        $earlier = DB::table('account_security_events')->where('action', 'traffic_limit')
            ->where('occurred_at', '>=', now('UTC')->subHours(48))
            ->where('occurred_at', '<', Carbon::createFromTimestamp(($report->first_minute ?? $now) * 60, 'UTC'));
        $report->earlier = $earlier->count();
        $windows = DB::table('security_incident_windows')->whereBetween('minute', [$week, $now - 1]);
        $report->sources = (clone $windows)->distinct()->count('source');
        $report->pending = (clone $windows)->whereNull('reviewed_at')->distinct()->count('source');
        $report->urgent = (clone $windows)->whereNull('reviewed_at')->where('severity', 4)->distinct()->count('source');

        $cloud = DB::table('security_cloudflare_events')->whereBetween('occurred_at', [now('UTC')->subWeek(), now('UTC')]);
        $edge = (clone $cloud)->selectRaw("COUNT(*) AS total,
            COUNT(CASE WHEN action = 'block' THEN 1 END) AS blocked,
            COUNT(CASE WHEN action = 'challenge' THEN 1 END) AS challenges")->first();
        $sync = DB::table('security_cloudflare_sync')->find(1);
        $connected = CloudflareIncidentJournal::configured();
        $delayed = $sync?->succeeded_at && Carbon::parse($sync->succeeded_at, 'UTC')->lt(now('UTC')->subMinutes(15));
        $incomplete = $sync?->incomplete_until && Carbon::parse($sync->incomplete_until, 'UTC')->isFuture();

        $groups = collect();
        if ($origin !== 'cloudflare') {
            $sources = $this->sources($windows, $filter);
            $groups = DB::query()->fromSub(clone $sources, 'networks')->groupBy('kind')
                ->selectRaw("kind, 'prokejem' AS origin, COUNT(*) AS networks, MAX(last_seen) AS last_seen,
                    MAX(severity) AS severity, SUM(requests) AS requests, SUM(blocked) AS blocked,
                    SUM(probes) AS probes, SUM(errors) AS errors, SUM(pending) AS pending")
                ->get();
            if (! $filter && $report->earlier) {
                $groups->push((object) ['kind' => 'archive', 'origin' => 'history',
                    'last_seen' => (clone $earlier)->max('occurred_at')]);
            }
        }
        if ($origin !== 'prokejem') {
            $remote = (clone $cloud)->groupBy('action', 'service', 'area')
                ->selectRaw("action, service, area, 'cloudflare' AS origin, MAX(id) AS ticket,
                    MAX(occurred_at) AS last_seen, MIN(occurred_at) AS first_seen, COUNT(*) AS windows,
                    COUNT(CASE WHEN reviewed_at IS NULL THEN 1 END) AS pending, MAX(reviewed_at) AS reviewed_at");
            $remote = $this->filter(DB::query()->fromSub($remote, 'interventions'), $filter)->get();
            foreach ($remote as $item) {
                $item->kind = "cf-$item->action-$item->area-$item->service";
                $groups->push($item);
            }
        }

        // Only the finite set of categories is sorted in memory, never the individual events.
        $groups = $groups->sortBy([['last_seen', 'desc'], ['kind', 'asc']]);
        $page = min($request->integer('incident_page', 1), max(1, (int) ceil($groups->count() / 12)));
        $params = array_filter(['origine' => $origin, 'etat' => $filter]);
        $incidents = (new LengthAwarePaginator($groups->forPage($page, 12)->values(), $groups->count(), 12, $page, [
            'path' => route('admin.security-activity'), 'pageName' => 'incident_page',
        ]))->appends($params)->fragment('sources');
        $archiveIndex = $groups->values()->search(fn ($row) => $row->origin === 'history');
        $archivePage = $archiveIndex === false ? 1 : intdiv($archiveIndex, 12) + 1;
        $report->archiveUrl = route('admin.security-activity', ($archiveIndex === false
            ? ['origine' => 'prokejem'] : $params) + ($archivePage > 1 ? ['incident_page' => $archivePage] : [])).'#inc-archive';
        $report->alerts = $incidents->contains('origin', 'history')
            ? $earlier->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get(['occurred_at', 'method'])
            : collect();
        $rows = $incidents->getCollection();
        $local = $rows->where('origin', 'prokejem');
        $history = collect();
        if ($local->isNotEmpty()) {
            $sourceRows = (clone $sources)->whereIn('kind', $local->pluck('kind'))
                ->orderByDesc('last_seen')->orderByDesc('ticket');
            $this->details($sourceRows, $local, 'networks', $request, $params, $page);
            $recent = DB::table('security_incident_windows')
                ->whereIn('source', $local->flatMap(fn ($row) => $row->details->pluck('source')))
                ->whereBetween('minute', [$week, $now - 1])
                ->select('source', 'first_seen', 'last_seen', 'requests', 'paths', 'blocked', 'severity', 'reviewed_at')
                ->orderByDesc('minute')->orderByDesc('id')->groupLimit(5, 'source');
            $history = $recent->get()->groupBy('source');
        }

        $remote = $rows->where('origin', 'cloudflare');
        if ($remote->isNotEmpty()) {
            $cases = [];
            $bindings = [];
            foreach ($remote as $item) {
                $cases[] = 'WHEN action = ? AND service = ? AND area = ? THEN ?';
                array_push($bindings, $item->action, $item->service, $item->area, $item->kind);
            }
            $cloud->select('id', 'occurred_at', 'reviewed_at')
                ->selectRaw('CASE '.implode(' ', $cases).' END AS kind', $bindings);
            $events = DB::query()->fromSub($cloud, 'classified')->whereNotNull('kind')
                ->orderByDesc('occurred_at')->orderByDesc('id');
            $this->details($events, $remote, 'windows', $request, $params, $page);
        }
        $format = static fn ($value) => (is_numeric($value)
            ? Carbon::createFromTimestamp($value * 60, 'UTC') : Carbon::parse($value, 'UTC'))
            ->timezone('Indian/Mayotte')->format('d/m à H:i:s');

        return compact('report', 'filter', 'incidents', 'history', 'format', 'now', 'origin', 'sync',
            'connected', 'edge', 'delayed', 'incomplete');
    }

    private function filter(Builder $query, ?string $filter): Builder
    {
        return $filter ? $query->where('pending', $filter === 'ouverts' ? '>' : '=', 0) : $query;
    }

    private function sources(Builder $windows, ?string $filter): Builder
    {
        $totals = $windows->groupBy('source')->select('source')
            ->selectRaw('MAX(id) AS ticket, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen,
                COUNT(*) AS windows, MAX(severity) AS severity, MAX(peak) AS peak, MAX(paths) AS paths,
                SUM(CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END) AS pending, MAX(reviewed_at) AS reviewed_at');
        foreach (['requests', 'probes', 'blocked', 'escalated', 'missing', 'errors', 'ok', 'protected_ok',
            'admin_ok', 'logins', 'refusals', 'auth_limits', 'global_limits'] as $metric) {
            $totals->selectRaw("SUM($metric) AS $metric");
        }
        $classified = DB::query()->fromSub($totals, 'totals')->select('totals.*')
            ->selectRaw("'prokejem' AS origin, ".self::REASON.' AS kind');

        return $this->filter(DB::query()->fromSub($classified, 'classified'), $filter);
    }

    private function details(Builder $query, Collection $groups, string $count, Request $request, array $params, int $page): void
    {
        $recent = (clone $query)->groupLimit(self::DETAIL_SIZE, 'kind')->get()->groupBy('kind');
        foreach ($groups as $group) {
            $group->expanded = $request->input('groupe') === $group->kind;
            $total = $group->$count;
            $index = $group->expanded
                ? min($request->integer('detail_page', 1), max(1, (int) ceil($total / self::DETAIL_SIZE))) : 1;
            $items = $index === 1 ? $recent->get($group->kind, collect())
                : (clone $query)->where('kind', $group->kind)->forPage($index, self::DETAIL_SIZE)->get();
            $group->details = (new LengthAwarePaginator($items, $total, self::DETAIL_SIZE, $index, [
                'path' => route('admin.security-activity'), 'pageName' => 'detail_page',
            ]))->appends($params + ['incident_page' => $page, 'groupe' => $group->kind])->fragment('inc-'.$group->kind);
        }
    }
}
