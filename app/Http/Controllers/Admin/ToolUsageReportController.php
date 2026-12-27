<?php

namespace App\Http\Controllers\Admin;

use App\Models\UsageDailyMetric;
use App\Services\ToolUsage;
use App\Support\ToolCatalog;
use App\Support\ToolTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ToolUsageReportController
{
    public function reset(Request $request): Response
    {
        abort_unless($request->user()?->isPrincipalAdmin(), 403);
        $input = $request->validate([
            'confirmation' => ['required', 'accepted'],
            'depuis' => ['required', 'integer', 'min:0'],
            'period' => ['sometimes', 'integer', 'in:1,7,30,90'],
            'outil' => ['sometimes', Rule::in(['all', ...array_keys(ToolUsage::pages())])],
        ]);
        $return = redirect()->route('admin.tools', $request->only('period', 'outil'));
        if (! ToolUsage::reset((int) $input['depuis'])) {
            return $return->with('error', 'Les statistiques ont déjà été réinitialisées. Aucun nouveau changement.');
        }

        return $return->with('success', 'Statistiques réinitialisées pour tous les outils. L’historique reste disponible.');
    }

    public function __invoke(Request $request): Response
    {
        $period = $request->integer('period', 30);
        $period = in_array($period, [1, 7, 30, 90], true) ? $period : 30;
        $pages = ToolUsage::pages();
        $page = $request->query('outil');
        $scope = is_string($page) && isset($pages[$page]) ? $page : 'all';
        $includeHistory = $request->boolean('historique');
        $reset = ToolUsage::lastReset($request);
        $resetAt = $reset ? Carbon::createFromTimestamp($reset, config('app.timezone')) : null;
        $sinceReset = $resetAt && ! $includeHistory && ! $request->boolean('cumul');
        $hasLegacy = false;
        $start = today()->subDays($period - 1);
        $end = today();
        $cut = $sinceReset && $resetAt->gte($start);
        if ($cut) {
            $start = $resetAt->copy()->startOfDay();
        }
        $labels = ['visitor' => 'Sessions'] + ToolUsage::BROWSER + ToolUsage::SERVER
            + ['trial' => 'Essais démarrés', 'paid' => 'Premiers abonnements réglés après essai', 'cents' => 'Premiers paiements en centimes'];
        $empty = array_fill_keys(array_keys($labels), 0);
        $totals = array_fill_keys(['all', ...array_keys($pages)], $empty);
        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $days[$day->toDateString()] = $empty;
        }
        $devices = ['desktop' => 0, 'mobile' => 0, 'tablet' => 0];
        $sources = ToolTraffic::sources() + ['previous' => ['Provenance indisponible', 'Ancienne mesure']];
        $channels = $countries = [];
        $export = [];
        $csv = $request->query('format') === 'csv';
        $record = function (string $key, string $date, string $event, int $count, int $gap = 0)
            use (&$days, &$totals, &$export, $scope, $csv, $start) {
                if (! isset($totals[$key][$event], $days[$date])) {
                    return false;
                }
                $visitor = $event === 'visitor';
                // The "all" visitor bucket is deduplicated across pages by the session.
                // Count a visitor once in the selected window, but once per day in the chart.
                $counted = ! $visitor || $gap > (int) $start->diffInDays($date);
                if ($counted) {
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

                return $counted && ($scope === $key || ($scope === 'all' && ! $visitor));
            };

        $metrics = UsageDailyMetric::query()->whereBetween('metric_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('event_name', array_map(fn ($name) => 'tool_'.$name, array_keys($empty)))
            ->where('route_name', 'like', 'tools.%')
            ->where('count', '>', 0)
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
            $window = 0;
            if (preg_match('/^r(\d+)\./', $suffix, $match)) {
                $window = (int) $match[1];
                $suffix = substr($suffix, strlen($match[0]));
            }
            if ($sinceReset && $window !== $reset) {
                continue;
            }
            [$suffix, $arrival] = array_pad(explode('.via.', $suffix, 2), 2, '');
            [$key, $gap, $marker] = array_pad(explode('.', $suffix, 3), 3, null);
            $event = substr($metric->event_name, 5);
            if ($event === 'visitor' && $marker === 'first') {
                if ($sinceReset) {
                    $gap = 90;
                } elseif ((int) $gap === 0) {
                    // This session already appears in today's pre-reset bucket.
                    continue;
                }
            }
            if (! $record($key, $metric->metric_date->toDateString(), $event, $metric->count, (int) $gap)) {
                continue;
            }
            if ($event === 'view' && isset($devices[$metric->device_type])) {
                $devices[$metric->device_type] += $metric->count;
            }
            [$source, $country] = array_pad(explode('.', $arrival, 2), 2, 'ZZ');
            $source = isset($sources[$source]) ? $source : 'previous';
            $channels[$source] ??= ['label' => $sources[$source][0], 'method' => $sources[$source][1],
                'visitor' => 0, 'view' => 0, 'starts' => 0, 'export' => 0, 'free' => 0, 'register' => 0];
            if (in_array($event, ['visitor', 'view', 'export', 'free', 'register'], true)) {
                $channels[$source][$event] += $metric->count;
            }
            if ($event === self::startEvent($key)) {
                $channels[$source]['starts'] += $metric->count;
            }
            if ($event === 'visitor') {
                $country = preg_match('/^[A-Z]{2}$/D', $country) ? $country : 'ZZ';
                $countries[$country] = ($countries[$country] ?? 0) + $metric->count;
            }
        }

        uasort($channels, fn ($a, $b) => [$b['visitor'], $b['view']] <=> [$a['visitor'], $a['view']]);
        arsort($countries);
        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($request->query('format') === 'canaux') {
            return response()->streamDownload(static function () use ($channels) {
                $file = fopen('php://output', 'w');
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['Provenance', 'Identification', 'Sessions', 'Vues', 'Débuts', 'Clics de téléchargement', 'PDF créés', 'Inscriptions'], ';', '"', '');
                foreach ($channels as $row) {
                    fputcsv($file, array_values($row), ';', '"', '');
                }
                fclose($file);
            }, 'canaux-'.$scope.'-'.$start->toDateString().'-'.$end->toDateString().'.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        // The source is set only on a measured trial activation. Count the
        // first subscription payment, never its renewals or a browser redirect.
        // Billing timestamps are precise to the second. Keep the second
        // containing the reset in history to avoid restoring earlier payments.
        $from = $cut ? $resetAt->copy()->addSecond() : $start;
        $admins = DB::table('users')->where('role', 'admin')->select('id');
        $trials = DB::table('document_trials')->whereNotNull('source')->whereNotIn('user_id', $admins)
            ->where('started_at', '>=', $from)->where('started_at', '<', $end->copy()->addDay())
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
            ->where('t.created_at', '>=', $from)->where('t.created_at', '<', $end->copy()->addDay())
            ->selectRaw('d.source, DATE(t.created_at) as paid_day, COUNT(*) as qty, SUM(t.amount) as gross')
            ->groupBy('d.source')->groupByRaw('DATE(t.created_at)')->get();
        foreach ($payments as $payment) {
            $record($payment->source, $payment->paid_day, 'paid', (int) $payment->qty);
            $record($payment->source, $payment->paid_day, 'cents', (int) round($payment->gross * 100));
        }
        if ($csv) {
            ksort($export);
            $audience = $sinceReset ? 'depuis-reset-'.$reset : ($includeHistory ? 'avec-historique' : 'hors-admin');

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
        $starts = [];
        foreach (array_keys($pages) as $key) {
            $starts[$key] = $totals[$key][self::startEvent($key)] ?? null;
        }

        return response()->view('admin.tools', compact('period', 'start', 'end', 'pages', 'scope', 'summary', 'days',
            'devices', 'totals', 'labels', 'includeHistory', 'hasLegacy', 'resetAt', 'sinceReset', 'channels', 'countries', 'starts'), 200, $headers);
    }

    private static function startEvent(string $key): ?string
    {
        return match (true) {
            isset(ToolCatalog::PAGES[$key]['kind']), $key === 'pdf-form' => 'start',
            $key === 'vat-calculator' => 'calculate',
            $key === 'compress', in_array(ToolCatalog::PAGES[$key]['group'] ?? '', ['edit', 'convert', 'compress'], true) => 'file',
            default => null,
        };
    }
}
