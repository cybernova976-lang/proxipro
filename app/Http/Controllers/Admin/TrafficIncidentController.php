<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CloudflareIncidentJournal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TrafficIncidentController extends Controller
{
    public function index(Request $request)
    {
        $selection = $request->validate([
            'etat' => ['nullable', 'string', 'in:ouverts,examines'],
            'origine' => ['nullable', 'string', 'in:prokejem,cloudflare'],
        ]);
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

        $local = $windows->groupBy('source')->select('source')
            ->selectRaw("'prokejem' AS origin, NULL AS action, NULL AS service, NULL AS area")
            ->selectRaw('MAX(id) AS ticket, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen,
                COUNT(*) AS windows, MAX(severity) AS severity, MAX(peak) AS peak, MAX(paths) AS paths,
                SUM(CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END) AS pending,
                MAX(CASE WHEN reviewed_at IS NULL THEN severity ELSE 0 END) AS priority,
                MAX(reviewed_at) AS reviewed_at');
        // Cloudflare groups are interventions, never users or local source IDs.
        // Paginate the combined result so a busy origin cannot hide the other.
        $remote = (clone $cloud)->groupBy('action', 'service', 'area')
            ->selectRaw("NULL AS source, 'cloudflare' AS origin, action, service, area,
                MAX(id) AS ticket, MIN(occurred_at) AS first_seen, MAX(occurred_at) AS last_seen,
                COUNT(*) AS windows, CASE WHEN action = 'block' THEN 2 ELSE 1 END AS severity,
                NULL AS peak, NULL AS paths, COUNT(CASE WHEN reviewed_at IS NULL THEN 1 END) AS pending,
                MAX(CASE WHEN reviewed_at IS NOT NULL THEN 0 WHEN action = 'block' THEN 2 ELSE 1 END) AS priority,
                MAX(reviewed_at) AS reviewed_at");
        foreach (['requests', 'probes', 'blocked', 'escalated', 'missing', 'errors', 'ok', 'protected_ok',
            'admin_ok', 'logins', 'refusals', 'auth_limits', 'global_limits'] as $metric) {
            $local->selectRaw("SUM($metric) AS $metric");
            $remote->selectRaw("NULL AS $metric");
        }
        $query = DB::query()->fromSub($local->unionAll($remote), 'journal');
        if ($origin) {
            $query->where('origin', $origin);
        }
        if ($filter) {
            $query->where('pending', $filter === 'ouverts' ? '>' : '=', 0);
        }
        $incidents = $query->orderByDesc('priority')->orderByDesc('last_seen')->orderBy('origin')->orderByDesc('ticket')
            ->paginate(12)->withQueryString()->fragment('sources');
        // Historical threshold notices have neither a review state nor an exact request count.
        $report->alerts = $report->earlier && $origin !== 'cloudflare' && ! $filter && $incidents->onFirstPage()
            ? $earlier->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get(['occurred_at', 'method'])
            : collect();
        $recent = DB::table('security_incident_windows')
            ->whereIn('source', $incidents->pluck('source'))->whereBetween('minute', [$week, $now - 1])
            ->select('source', 'first_seen', 'last_seen', 'requests', 'paths', 'blocked', 'severity', 'reviewed_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY source ORDER BY minute DESC) AS position_in_history');
        $history = DB::query()->fromSub($recent, 'signals')->where('position_in_history', '<=', 5)
            ->orderBy('position_in_history')->get()->groupBy('source');
        $groups = $incidents->getCollection()->where('origin', 'cloudflare');
        $cloudHistory = collect();
        if ($groups->isNotEmpty()) {
            $recentCloud = $cloud->where(function ($query) use ($groups) {
                foreach ($groups as $group) {
                    $query->orWhere(['action' => $group->action, 'service' => $group->service, 'area' => $group->area]);
                }
            })->select('action', 'service', 'area', 'occurred_at', 'reviewed_at')
                ->selectRaw('ROW_NUMBER() OVER (PARTITION BY action, service, area ORDER BY occurred_at DESC, id DESC) AS position_in_history');
            $cloudHistory = DB::query()->fromSub($recentCloud, 'events')->where('position_in_history', '<=', 5)
                ->orderBy('position_in_history')->get()->groupBy(fn ($e) => "$e->action/$e->service/$e->area");
        }
        $format = static fn ($value) => (is_numeric($value)
            ? Carbon::createFromTimestamp($value * 60, 'UTC') : Carbon::parse($value, 'UTC'))
            ->timezone('Indian/Mayotte')->format('d/m à H:i:s');

        return response()->view('admin.security.incidents', compact('report', 'filter', 'incidents', 'history', 'format', 'now',
            'origin', 'sync', 'connected', 'edge', 'delayed', 'incomplete', 'cloudHistory'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $request, CloudflareIncidentJournal $journal)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $request->validate(['export' => ['required', 'file', 'max:4096']]);
        $data = json_decode($request->file('export')->get(), true, 32);
        $events = $data['data']['viewer']['zones'][0]['firewallEventsAdaptive'] ?? $data['events'] ?? $data;
        if (is_array($events) && isset($events['rayName'])) {
            $events = [$events];
        }
        if (! is_array($events) || ! array_is_list($events) || count($events) > 2000) {
            return back()->withErrors(['export' => 'Sélectionnez un export JSON Cloudflare de 2 000 événements maximum.']);
        }
        $result = $journal->import($events);
        if (! $result['accepted']) {
            return back()->withErrors(['export' => 'Aucun blocage ou contrôle reconnu pour prokejem.fr sur les sept derniers jours.']);
        }

        return redirect()->route('admin.security-activity.incidents', ['origine' => 'cloudflare'])
            ->with('review_message', "Import Cloudflare terminé. Événements ajoutés hors doublons · ".$result['added']);
    }

    public function reviewCloudflare(Request $request, int $event)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $events = DB::table('security_cloudflare_events')->where('occurred_at', '>=', now('UTC')->subWeek());
        $record = (clone $events)->find($event);
        abort_unless($record, 404);
        $events->where('service', $record->service)->where('action', $record->action)->where('area', $record->area)
            ->where('id', '<=', $event)->whereNull('reviewed_at')
            ->update(['reviewed_at' => now('UTC'), 'reviewed_by' => $request->user()->id]);

        return $this->reviewed($request);
    }

    public function review(Request $request, int $window)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $start = intdiv(now()->timestamp, 60) - 10080;
        $record = DB::table('security_incident_windows')->where('minute', '>=', $start)->find($window);
        abort_unless($record, 404);
        // Only acknowledge rows visible at the time the form was rendered.
        DB::table('security_incident_windows')->where('source', $record->source)
            ->where('minute', '>=', $start)->where('id', '<=', $window)->whereNull('reviewed_at')
            ->update(['reviewed_at' => now('UTC'), 'reviewed_by' => $request->user()->id]);

        return $this->reviewed($request);
    }

    private function reviewed(Request $request)
    {
        $params = array_filter([
            'origine' => in_array($request->query('origine'), ['cloudflare', 'prokejem'], true) ? $request->query('origine') : null,
            'etat' => in_array($request->query('etat'), ['ouverts', 'examines'], true) ? $request->query('etat') : null,
        ]);

        return redirect()->route('admin.security-activity.incidents', $params)
            ->with('review_message', 'Relevés examinés. Toute nouvelle activité suspecte sera signalée séparément.');
    }
}
