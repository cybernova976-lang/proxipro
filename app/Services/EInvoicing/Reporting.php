<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Support\DocumentTotals;

/** Per-document inputs for the platform. No private customer details, no fiscal declaration. */
final class Reporting
{
    public static function prepare(ProInvoice $invoice, array $route, bool $simulated = false): array
    {
        if ((! in_array($route['route'], ['invoice', 'consumer'], true) && ! (isset(Routing::FOREIGN[$route['country'] ?? '']) && Routing::foreignSale($invoice, $route)))
            || $invoice->operation_type === 'mixed' || $invoice->isCreditNote() || $invoice->isDeposit()
            || (float) $invoice->deposit_deducted > 0 || (float) $invoice->credited_total > 0
            || ($invoice->seller_snapshot['commercial']['vat_regime'] ?? null) !== 'standard') {
            return [];
        }

        $fmt = static fn ($value) => number_format($value, 2, '.', '');
        $groups = DocumentTotals::breakdown($invoice->items, (float) $invoice->tax_rate);
        $data = [];
        if ($route['route'] === 'consumer') {
            $data['transaction'] = [
                'date' => $invoice->finalized_at->toDateString(), 'currency' => 'EUR', 'role_code' => 'SE',
                'category_code' => $invoice->operation_type === 'goods' ? 'TLB1' : 'TPS1',
                'tax_exclusive_amount' => $fmt($invoice->subtotal), 'tax_total' => $fmt($invoice->tax_amount),
                'tax_subtotals' => array_map(fn ($g) => ['tax_percent' => $fmt($g['rate']),
                    'taxable_amount' => $fmt($g['base']), 'tax_total' => $fmt($g['tax'])], $groups),
            ];
        }
        if ($route['route'] === 'international') {
            $data['international'] = ['number' => $invoice->invoice_number, 'date' => $invoice->finalized_at->toDateString(),
                'country' => $route['country'], 'currency' => 'EUR', 'tax_exclusive_amount' => $fmt($invoice->subtotal), 'tax_total' => $fmt($invoice->tax_amount),
                'tax_subtotals' => array_map(fn ($g) => ['tax_percent' => $fmt($g['rate']), 'taxable_amount' => $fmt($g['base']), 'tax_total' => $fmt($g['tax'])], $groups)];
        }
        if (! $simulated && $invoice->exists && $route['collection'] && (float) $invoice->partial_received > 0) {
            foreach ($invoice->receipts()->orderBy('id')->get() as $payment) {
                $parts = [];
                foreach ($payment->allocation ?? [] as $rate => $cents) {
                    if ($cents > 0) {
                        $parts[] = ['tax_percent' => (string) $rate, 'amount' => $fmt($cents / 100), 'currency_code' => 'EUR'];
                    }
                }
                if (! $parts || array_sum($payment->allocation) !== (int) round(100 * $payment->amount)) {
                    return [];
                }
                $date = $payment->received_on->toDateString();
                $data['receipts'][$payment->id] = $route['route'] === 'consumer' ? ['date' => $date, 'subtotals' => $parts]
                    : [['reported_data' => array_map(fn ($g) => ['value_percent' => $g['tax_percent'], 'amount' => $g['amount'],
                        'currency_code' => 'EUR', 'type_code' => 'MEN', 'date' => $date], $parts)]];
            }

            return $data;
        }
        $date = $simulated ? today() : $invoice->paid_at;
        if ($route['collection'] && $date && ($simulated || $invoice->status === 'paid')) {
            if ($route['route'] === 'consumer') {
                $data['payment'] = ['date' => $date->toDateString(), 'subtotals' => array_map(fn ($g) => [
                    'tax_percent' => $fmt($g['rate']), 'amount' => $fmt($g['base'] + $g['tax']), 'currency_code' => 'EUR',
                ], $groups)];
            } else {
                $data['event'] = [['reported_data' => array_map(fn ($g) => [
                    'value_percent' => $fmt($g['rate']), 'amount' => $fmt($g['base'] + $g['tax']),
                    'currency_code' => 'EUR', 'type_code' => 'MEN', 'date' => $date->toDateString(),
                ], $groups)]];
            }
        }

        return $data;
    }
}
