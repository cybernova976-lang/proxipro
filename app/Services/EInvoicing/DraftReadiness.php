<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Services\InvoiceAdjustments;
use App\Support\CommercialIdentity;
use App\Support\DocumentTotals;
use DomainException;
use Illuminate\Validation\ValidationException;

final class DraftReadiness
{
    /** Run the same commercial checks and CII serialization on a detached copy. */
    public static function inspect(ProInvoice $invoice, array $choices): array
    {
        $copy = clone $invoice;
        $destination = $choices['destination'] ?? null;
        $operation = $choices['operation'] ?? null;
        $public = ($choices['public'] ?? '') === '1';
        $destination = is_string($destination) && isset(CommercialIdentity::TERRITORIES[$destination]) ? $destination : null;
        $operation = is_string($operation) && isset(CommercialIdentity::TERRITORIES[$operation]) ? $operation : null;
        $country = $choices['country'] ?? null;
        $country = is_string($country) && isset(Routing::FOREIGN[$country]) ? $country : null;
        $errors = [];
        $draft = $copy->status === 'draft' && ! $copy->finalized_at;
        if ($draft) {
            try {
                CommercialIdentity::beforeIssue($copy);
            } catch (ValidationException $problem) {
                foreach ($problem->errors() as $key => $messages) {
                    $anchor = match (true) {
                        $key === 'client_name' => 'clientName',
                        $key === 'client_address' => 'clientAddress',
                        str_starts_with($key, 'items') => 'invoiceItems',
                        in_array($key, ['date', 'due_date'], true) => 'due_date',
                        str_starts_with($key, 'client_') => 'fx-buyer',
                        in_array($key, ['payment_terms', 'late_penalty_rate', 'early_payment_discount'], true) => 'fx-payment',
                        in_array($key, ['subject', 'service_date', 'operation_type'], true) => 'fx-details',
                        default => 'fx-seller',
                    };
                    $errors[$messages[0]] = $anchor;
                }
            }
            $copy->deposit_deducted = app(InvoiceAdjustments::class)->deductibleDeposits($copy);
            $copy->status = 'sent';
            $copy->invoice_number = 'SIMULATION';
            $copy->finalized_at = now();
        }
        $route = Routing::diagnose($copy, $destination, $public, $operation);
        $notes = Routing::pointsToCheck($copy);
        $rates = DocumentTotals::breakdown($copy->items ?? [], (float) $copy->tax_rate);
        $tested = false;
        if ($draft && ! $errors) {
            try {
                $cii = new Cii;
                $target = $destination === 'other' ? $country : $destination;
                if ($target) {
                    $cii->build($copy, $target);
                    $tested = true;
                } else {
                    $cii->check($copy);
                }
            } catch (DomainException $problem) {
                $message = $problem->getMessage();
                $errors[$message] = match (true) {
                    str_contains($message, 'client') => 'fx-buyer',
                    str_contains($message, 'TVA') => 'fx-seller',
                    default => 'invoiceItems',
                };
            }
        }
        $deposit = (float) $copy->deposit_deducted;
        $due = $copy->balance();
        $remaining = [];
        if (! $copy->isCreditNote() && $copy->status !== 'cancelled' && $copy->items && $due > 0) {
            $remaining = \App\Services\InvoiceReceipts::remainingByRate($copy);
            if (! $remaining && count($rates) === 1) {
                $remaining[number_format($rates[0]['rate'], 2, '.', '')] = (int) round($due * 100);
            }
            if (! $remaining && count($rates) > 1) {
                $notes[] = 'Le solde global est connu. Les règlements et corrections ne permettent pas de le répartir par taux de TVA. Vérifiez les pièces liées avant toute déclaration.';
            }
        }
        $strict = $tested && $operation && $route['route'] === 'invoice';

        return compact('draft', 'errors', 'route', 'notes', 'rates', 'deposit', 'due', 'remaining', 'tested', 'strict', 'country', 'operation');
    }

    public static function enforce(ProInvoice $invoice, array $choices): void
    {
        $result = self::inspect($invoice, $choices);
        if (! $result['strict']) {
            throw ValidationException::withMessages(['facturx' => array_key_first($result['errors'])
                ?? 'Confirmez les territoires et le circuit de facturation électronique avant de finaliser.']);
        }
    }
}
