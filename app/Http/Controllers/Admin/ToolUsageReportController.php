<?php

namespace App\Http\Controllers\Admin;

use App\Models\UsageDailyMetric;
use App\Services\ToolUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ToolUsageReportController
{
    public function __invoke(Request $request): Response
    {
        $period = $request->integer('period', 30);
        $period = in_array($period, [1, 7, 30, 90], true) ? $period : 30;
        $pages = ToolUsage::pages();
        $page = $request->query('outil');
        $scope = is_string($page) && isset($pages[$page]) ? $page : 'all';
        $includeHistory = $request->boolean('historique');
        $hasLegacy = false;
        $start = today()->subDays($period - 1);
        $end = today();
        $labels = ['visitor' => 'Sessions'] + ToolUsage::BROWSER + ToolUsage::SERVER
            + ['trial' => 'Essais démarrés', 'paid' => 'Premiers abonnements réglés après essai', 'cents' => 'Premiers paiements en centimes'];
        $empty = array_fill_keys(array_keys($labels), 0);
        $totals = array_fill_keys(['all', ...array_keys($pages)], $empty);
        $days = [];
        for ($i = 0; $i < $period; $i++) {
            $days[$start->copy()->addDays($i)->toDateString()] = $empty;
        }
        $devices = ['desktop' => 0, 'mobile' => 0, 'tablet' => 0];
        $export = [];
        $csv = $request->query('format') === 'csv';
        $record = function (string $key, string $date, string $event, int $count, int $gap = 0)
            use (&$days, &$totals, &$export, $scope, $csv, $start) {
                if (! isset($totals[$key][$event], $days[$date])) {
                    return;
                }
                $visitor = $event === 'visitor';
                // The "all" visitor bucket is deduplicated across pages by the session.
                // Count a visitor once in the selected window, but once per day in the chart.
                if (! $visitor || $gap > (int) $start->diffInDays($date)) {
                    $totals[$key][$event] += $count;
                    if (! $visitor) {
                        $totals['all'][$event] += $count;
                    }
                }
                if ($scope === $key || ($scope === 'all' && ! $visitor)) {
                    $days[$date][$event] += $count;
                }
                if ($csv && $key !== 'all' && ($scope === 'all' || $scope === $key)) {
                    $export[$date][$key][$event] = ($export[$date][$key][$event] ?? 0) + $count;
                }
            };

        $metrics = UsageDailyMetric::query()->whereBetween('metric_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('event_name', array_map(fn ($name) => 'tool_'.$name, array_keys($empty)))
            ->where('route_name', 'like', 'tools.%')
            ->select(['metric_date', 'route_name', 'event_name', 'device_type', 'count'])->cursor();
        foreach ($metrics as $metric) {
            // Legacy counters contain no identities. Never guess a correction
            // or mix them into the default totals, devices, chart or CSV.
            $filtered = str_starts_with($metric->route_name, ToolUsage::METRIC_PREFIX);
            if (! $filtered) {
                $hasLegacy = true;
                if (! $includeHistory) {
                    continue;
                }
            }
            $suffix = substr($metric->route_name, strlen($filtered ? ToolUsage::METRIC_PREFIX : 'tools.'));
            [$key, $gap] = array_pad(explode('.', $suffix, 2), 2, 0);
            $event = substr($metric->event_name, 5);
            $record($key, $metric->metric_date->toDateString(), $event, $metric->count, (int) $gap);
            if ($event === 'view' && ($scope === 'all' || $scope === $key) && isset($devices[$metric->device_type])) {
                $devices[$metric->device_type] += $metric->count;
            }
        }

        // The source is set only on a measured trial activation. Count the
        // first subscription payment, never its renewals or a browser redirect.
        $admins = DB::table('users')->where('role', 'admin')->select('id');
        $trials = DB::table('document_trials')->whereNotNull('source')->whereNotIn('user_id', $admins)
            ->where('started_at', '>=', $start)->where('started_at', '<', $end->copy()->addDay())
            ->selectRaw('source, DATE(started_at) as started_day, COUNT(*) as qty')
            ->groupBy('source')->groupByRaw('DATE(started_at)')->get();
        foreach ($trials as $trial) {
            $record($trial->source, $trial->started_day, 'trial', (int) $trial->qty);
        }
        $firstPayments = DB::table('transactions')->where('type', 'SUBSCRIPTION')
            ->where('status', 'completed')->where('amount', '>', 0)->whereNotNull('stripe_session_id')
            ->selectRaw('MIN(id) as first_id')->groupBy('user_id');
        $payments = DB::table('transactions as t')
            ->joinSub($firstPayments, 'f', 't.id', '=', 'f.first_id')
            ->join('document_trials as d', 'd.user_id', '=', 't.user_id')
            ->whereNotIn('d.user_id', $admins)
            ->whereNotNull('d.source')->whereColumn('t.created_at', '>=', 'd.started_at')
            ->where('t.created_at', '>=', $start)->where('t.created_at', '<', $end->copy()->addDay())
            ->selectRaw('d.source, DATE(t.created_at) as paid_day, COUNT(*) as qty, SUM(t.amount) as gross')
            ->groupBy('d.source')->groupByRaw('DATE(t.created_at)')->get();
        foreach ($payments as $payment) {
            $record($payment->source, $payment->paid_day, 'paid', (int) $payment->qty);
            $record($payment->source, $payment->paid_day, 'cents', (int) round($payment->gross * 100));
        }
        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($csv) {
            ksort($export);
            $audience = $includeHistory ? 'avec-historique' : 'hors-admin';

            return response()->streamDownload(static function () use ($labels, $export, $pages) {
                $file = fopen('php://output', 'w');
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['Date', 'Outil', 'Indicateur', 'Nombre'], ';', '"', '');
                foreach ($export as $date => $byPage) {
                    foreach ($byPage as $key => $counts) {
                        foreach ($counts as $event => $count) {
                            fputcsv($file, [$date, $pages[$key], $labels[$event], $count], ';', '"', '');
                        }
                    }
                }
                fclose($file);
            }, 'prokejem-outils-'.$scope.'-'.$audience.'-'.$start->toDateString().'.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $summary = $totals[$scope];
        uksort($pages, fn ($a, $b) => $totals[$b]['view'] <=> $totals[$a]['view']);

        return response()->view('admin.tools', compact('period', 'start', 'end', 'pages', 'scope', 'summary', 'days',
            'devices', 'totals', 'labels', 'includeHistory', 'hasLegacy'), 200, $headers);
    }
}
