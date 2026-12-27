<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TrafficIncidentController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['etat' => ['nullable', 'in:ouverts,examines']])['etat'] ?? null;
        $now = intdiv(now()->timestamp, 60);
        $week = $now - 10080;
        $report = DB::table('security_traffic_minutes')->whereBetween('minute', [$week, $now - 1])
            ->selectRaw('COUNT(*) AS coverage, MIN(minute) AS first_minute, MAX(minute) AS latest,
                SUM(probes) AS probes, SUM(blocked) AS blocked, SUM(escalated) AS escalated,
                SUM(errors) AS errors, SUM(refusals) AS refusals, SUM(devices) AS devices,
                SUM(omitted) AS omitted, SUM(CASE WHEN partial THEN 1 ELSE 0 END) AS partial_minutes')
            ->first();
        // Threshold alerts have no source identifier. Never assign them to a new source.
        $report->earlier = DB::table('account_security_events')->where('action', 'traffic_limit')
            ->where('occurred_at', '>=', now('UTC')->subHours(48))
            ->where('occurred_at', '<', Carbon::createFromTimestamp(($report->first_minute ?? $now) * 60, 'UTC'))->count();
        $windows = DB::table('security_incident_windows')->whereBetween('minute', [$week, $now - 1]);
        $report->sources = (clone $windows)->distinct()->count('source');
        $report->pending = (clone $windows)->whereNull('reviewed_at')->distinct()->count('source');
        $report->urgent = (clone $windows)->whereNull('reviewed_at')->where('severity', 4)->distinct()->count('source');

        $query = $windows->groupBy('source')->select('source')
            ->selectRaw('MAX(id) AS ticket, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen,
                COUNT(*) AS windows, MAX(severity) AS severity, MAX(peak) AS peak, MAX(paths) AS paths,
                SUM(CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END) AS pending,
                MAX(CASE WHEN reviewed_at IS NULL THEN severity ELSE 0 END) AS priority,
                MAX(reviewed_at) AS reviewed_at');
        foreach (['requests', 'probes', 'blocked', 'escalated', 'missing', 'errors', 'ok', 'protected_ok',
            'admin_ok', 'logins', 'refusals', 'auth_limits', 'global_limits'] as $metric) {
            $query->selectRaw("SUM($metric) AS $metric");
        }
        if ($filter) {
            $query->havingRaw('SUM(CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END) '.($filter === 'ouverts' ? '> 0' : '= 0'));
        }
        $incidents = $query->orderByDesc('priority')->orderByDesc('last_seen')->orderBy('source')
            ->paginate(12)->withQueryString()->fragment('sources');
        $recent = DB::table('security_incident_windows')
            ->whereIn('source', $incidents->pluck('source'))->whereBetween('minute', [$week, $now - 1])
            ->select('source', 'first_seen', 'last_seen', 'requests', 'paths', 'blocked', 'severity', 'reviewed_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY source ORDER BY minute DESC) AS position_in_history');
        $history = DB::query()->fromSub($recent, 'signals')->where('position_in_history', '<=', 5)
            ->orderBy('position_in_history')->get()->groupBy('source');
        $format = static fn ($value) => (is_numeric($value)
            ? Carbon::createFromTimestamp($value * 60, 'UTC') : Carbon::parse($value, 'UTC'))
            ->timezone('Indian/Mayotte')->format('d/m à H:i:s');

        return response()->view('admin.security.incidents', compact('report', 'filter', 'incidents', 'history', 'format', 'now'))
            ->header('Cache-Control', 'private, no-store');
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

        return redirect()->route('admin.security-activity.incidents')
            ->with('review_message', 'Relevés examinés. Toute nouvelle activité suspecte sera signalée séparément.');
    }
}
