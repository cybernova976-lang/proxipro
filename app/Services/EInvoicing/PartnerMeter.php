<?php

namespace App\Services\EInvoicing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Contract-wide counters, independent of dashboard pagination. No OAuth, payloads or invoice files. */
final class PartnerMeter
{
    public static function month(string $month): array
    {
        $start = CarbonImmutable::parse($month.'-01', 'Europe/Paris')->startOfMonth();
        $checks = DB::table('einvoice_first_checks')->where('month', $month)->pluck('siren', 'company_id');
        $events = DB::table('electronic_events as e')
            ->join('electronic_documents as d', 'd.id', '=', 'e.electronic_document_id')
            ->where('d.scope', 'member')
            ->where('e.created_at', '>=', $start->utc())->where('e.created_at', '<', $start->addMonth()->utc());

        // Exactly one acknowledgement per document, not its later status updates.
        $volumes = (clone $events)->where('d.remote_id', '>', 0)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('d.direction', 'out')->where('e.token', 'result-submit'))
                ->orWhere(fn ($q) => $q->where('d.direction', 'in')->where('e.token', 'original')))
            ->groupBy('d.user_id')->selectRaw('d.user_id, count(distinct d.id) as volume')
            ->pluck('volume', 'user_id');

        // One provisional reporting unit per business and local day of acknowledgement.
        $days = [];
        foreach ($events->where('e.token', 'like', 'result-%')->where('e.code', 'like', 'report-%')
            ->where('e.code', '!=', 'report-error')->select('d.user_id', 'e.created_at')->cursor() as $row) {
            $day = CarbonImmutable::parse($row->created_at, 'UTC')->tz('Europe/Paris')->toDateString();
            $days[$row->user_id][$day] = true;
        }
        $reporting = array_map('count', $days);
        $documents = (int) $volumes->sum();
        $units = $documents + array_sum($reporting);
        $api = InvoiceEconomics::monthlyApi($units);
        $estimate = $api + 2 * $checks->count();
        $statement = PartnerUsage::summary(DB::table('einvoice_usage')->where('month', $month)->get());
        $difference = $statement['imported'] ? $statement['cost'] - $estimate : null;
        $cost = $statement['imported'] ? $statement['cost'] : $estimate;

        return compact('month', 'checks', 'volumes', 'reporting', 'documents', 'units', 'api',
            'estimate', 'statement', 'cost', 'difference');
    }

    public static function company(array $meter, int $userId, int $companyId, string $siren): array
    {
        $checks = (int) ($meter['checks']->get($companyId) === $siren);
        $units = $meter['volumes']->get($userId, 0) + ($meter['reporting'][$userId] ?? 0);
        $cost = 2 * $checks + ($meter['units'] ? $meter['api'] * $units / $meter['units'] : 0);

        return compact('checks', 'units', 'cost');
    }
}
