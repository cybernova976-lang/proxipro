<?php

namespace App\Services;

use App\Models\User;
use App\Services\EInvoicing\PurchaseLedger as Ledger;
use Carbon\CarbonImmutable;

final class FinanceOverview
{
    /** TTC in cents. A credit belongs to the month it is issued, never the month of the original sale. */
    public function for(User $user, CarbonImmutable $end): array
    {
        $today = CarbonImmutable::today('Europe/Paris');
        $months = [];
        foreach (range(5, 0) as $i) {
            $date = $end->startOfMonth()->subMonths($i);
            $months[$date->format('Y-m')] = [
                'label' => $date->locale('fr')->isoFormat('MMM YY'),
                'sales' => 0, 'receipts' => 0, 'purchases' => 0, 'paid' => 0,
            ];
        }
        $book = static function (?string $date, string $key, int $amount) use (&$months) {
            $month = substr((string) $date, 0, 7);
            if (isset($months[$month])) {
                $months[$month][$key] += $amount;
            }
        };
        $pending = ['in' => 0, 'out' => 0, 'lateIn' => 0, 'lateOut' => 0, 'soonIn' => 0, 'soonOut' => 0];
        $events = [];
        $review = 0;
        $add = static function (string $side, ?string $due, int $amount, string $party, string $number, string $url) use (&$pending, &$events, $today) {
            if ($amount <= 0) {
                return;
            }
            $pending[$side] += $amount;
            if ($due && $due < $today->toDateString()) {
                $pending['late'.ucfirst($side)] += $amount;
            } elseif ($due && $due <= $today->addDays(30)->toDateString()) {
                $pending['soon'.ucfirst($side)] += $amount;
            }
            $events[] = compact('side', 'due', 'amount', 'party', 'number', 'url');
        };

        $sales = $user->proInvoices()->whereNotNull('finalized_at')->where('status', '!=', 'draft')
            ->select(['id', 'finalized_at', 'paid_at', 'status', 'currency', 'kind', 'total', 'credited_total', 'deposit_deducted',
                'partial_received', 'due_date', 'invoice_number', 'client_name'])
            ->with('receipts:id,pro_invoice_id,received_on,amount,settles');
        foreach ($sales->lazyById(200) as $invoice) {
            if ($invoice->currency !== 'EUR') {
                $review++;

                continue;
            }
            if ($invoice->status === 'cancelled' && (float) $invoice->credited_total <= 0) {
                continue;
            }
            $total = Ledger::cents($invoice->total);
            $book($invoice->finalized_at->toDateString(), 'sales', $invoice->isCreditNote()
                ? -abs($total) : $total - Ledger::cents($invoice->deposit_deducted));
            if ($invoice->isCreditNote()) {
                continue;
            }
            foreach ($invoice->receipts as $receipt) {
                $book($receipt->received_on->toDateString(), 'receipts', Ledger::cents($receipt->amount));
            }
            // Older paid invoices have no settlement row. Never count the final installment twice.
            if ($invoice->status === 'paid' && ! $invoice->receipts->contains('settles', true)) {
                $book($invoice->paid_at?->toDateString(), 'receipts', max(0, $total - Ledger::cents($invoice->deposit_deducted)
                    - Ledger::cents($invoice->partial_received)));
            }
            if ($invoice->canRecordPayment()) {
                $add('in', $invoice->due_date?->toDateString(), (int) round($invoice->balance() * 100),
                    (string) $invoice->client_name, $invoice->invoice_number, route('pro.invoices.show', $invoice));
            }
        }
        foreach (Ledger::rows($user, []) as $row) {
            if ($row['state'] === 'excluded') {
                continue;
            }
            if ($row['state'] === 'review' || $row['meta']['currency'] !== 'EUR' || $row['total'] === null) {
                $review++;

                continue;
            }
            $credit = $row['state'] === 'credit';
            $book($row['issue'], 'purchases', $credit ? -abs($row['total']) : $row['total']);
            if ($credit) {
                continue;
            }
            if ($row['paid']) {
                $book($row['paid'], 'paid', $row['balance']);
            } elseif ($row['state'] !== 'paid') {
                $add('out', $row['due'], $row['balance'], (string) $row['meta']['counterparty'], (string) $row['meta']['number'],
                    route('pro.einvoices.show', $row['id']));
            }
        }
        $events = collect($events)->sortBy(fn ($e) => $e['due'] ?: '9999-12-31')->take(6);
        $current = end($months);
        $peak = max(1, ...array_column($months, 'receipts'), ...array_column($months, 'paid'));

        return compact('months', 'current', 'events', 'pending', 'review', 'peak', 'today', 'end');
    }
}
