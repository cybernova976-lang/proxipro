<?php

namespace App\Services;

use App\Models\ElectronicDocument;
use App\Models\ProInvoice;
use App\Models\ProInvoiceReceipt;
use App\Models\User;
use App\Services\EInvoicing\Archive;
use App\Support\DocumentTotals;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InvoiceReceipts
{
    /** Money is allocated in cents. Never guess which lines a multi-rate payment settled. */
    public static function remainingByRate(ProInvoice $invoice): array
    {
        if ((float) $invoice->credited_total || (float) $invoice->deposit_deducted || ! $invoice->items) {
            return [];
        }
        $groups = DocumentTotals::breakdown($invoice->items, (float) $invoice->tax_rate);
        $cents = [];
        foreach ($groups as $g) {
            $cents[number_format($g['rate'], 2, '.', '')] = (int) round(100 * ($g['base'] + $g['tax']));
        }
        if ($invoice->partial_received > 0) {
            foreach ($invoice->receipts()->where('settles', false)->get() as $payment) {
                foreach ($payment->allocation ?? [] as $rate => $amount) {
                    $cents[$rate] -= $amount;
                }
            }
        }

        return $cents && min($cents) >= 0 && array_sum($cents) === (int) round($invoice->balance() * 100) ? $cents : [];
    }

    /** Caller holds the invoice row lock and owns the transaction. */
    public static function record(ProInvoice $invoice, array $data): ProInvoiceReceipt
    {
        $balance = (int) round(100 * $invoice->balance());
        $amount = isset($data['amount']) ? (int) round(100 * (float) $data['amount']) : $balance;
        $reference = $data['receipt_key'] ?? (string) Str::uuid();
        $date = $data['received_on'] ?? today()->toDateString();
        $last = $invoice->receipts()->latest('received_on')->first()?->received_on->toDateString();
        if ($amount < 1 || $amount > $balance || $invoice->isCreditNote() || $invoice->paid_at
            || (isset($data['expected_balance']) && (int) round(100 * $data['expected_balance']) !== $balance)
            || $invoice->receipts()->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['amount' => 'Montant supérieur au solde ou règlement déjà compté. Actualisez la facture.']);
        }
        if (($last && $date < $last) || ($invoice->finalized_at && $date < $invoice->finalized_at->toDateString()) || $date > today()->toDateString()) {
            throw ValidationException::withMessages(['received_on' => 'Choisissez une date entre l’émission ou le dernier règlement et aujourd’hui.']);
        }

        $settles = $balance === $amount;
        $allocation = self::remainingByRate($invoice);
        if (! $settles && $allocation) {
            if (count($allocation) === 1) {
                $allocation[array_key_first($allocation)] = $amount;
            } else {
                foreach (array_keys($allocation) as $i => $rate) {
                    $part = (int) round((float) ($data['parts'][$i] ?? 0) * 100);
                    if ($part < 0 || $part > $allocation[$rate]) {
                        throw ValidationException::withMessages(['parts' => 'Vérifiez le solde de chaque taux de TVA.']);
                    }
                    $allocation[$rate] = $part;
                }
                if (array_sum($allocation) !== $amount) {
                    throw ValidationException::withMessages(['parts' => 'La somme des montants par taux doit correspondre au règlement TTC.']);
                }
            }
        }
        $receipt = $invoice->receipts()->create(['method' => $data['payment_method'], 'amount' => $amount / 100,
            'received_on' => $date, 'reference' => $reference, 'allocation' => $allocation, 'settles' => $settles]);
        if (! $settles) {
            $invoice->forceFill(['partial_received' => ((int) round($invoice->partial_received * 100) + $amount) / 100])->save();
            $doc = ElectronicDocument::where('pro_invoice_id', $invoice->id)->where('user_id', $invoice->user_id)->first(['id']);
            if ($doc) {
                Archive::log($doc, 'receipt-'.$receipt->id, 'partial', ['number' => $invoice->invoice_number, 'date' => $date, 'amount' => $amount / 100]);
            }
        }

        return $receipt;
    }

    /** Full historical payments stay in pro_invoices. Split off installments on their actual dates. */
    public static function collected(User $user, ?CarbonInterface $from = null, ?CarbonInterface $until = null): float
    {
        $settled = $user->proInvoices()->where('status', 'paid');
        $parts = self::partials($user);
        if ($from) {
            $settled->whereDate('paid_at', '>=', $from);
            $parts->where('received_on', '>=', $from->toDateString());
        }
        if ($until) {
            $settled->whereDate('paid_at', '<=', $until);
            $parts->whereDate('received_on', '<=', $until->toDateString());
        }

        return round($settled->sum(\Illuminate\Support\Facades\DB::raw(ProInvoice::BALANCE_SQL)) + $parts->sum('amount'), 2);
    }

    public static function partials(User $user)
    {
        return ProInvoiceReceipt::whereIn('pro_invoice_id', $user->proInvoices()->select('id'))->where('settles',false);
    }
}
