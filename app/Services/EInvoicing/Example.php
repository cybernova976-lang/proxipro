<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Support\CommercialIdentity;
use App\Support\DocumentTotals;

/** No member details or ledger entries in the test pipeline. */
final class Example
{
    public static function invoice(string $scenario, bool $sandbox = false): ProInvoice
    {
        $incoming = $scenario === 'supplier';
        $consumer = $scenario === 'consumer';
        $seller = $sandbox ? (string) config('einvoicing.sandbox.seller') : '999999998';
        $buyer = $sandbox ? (string) config('einvoicing.sandbox.buyer') : '999999980';
        $vat = static fn ($number) => 'FR'.sprintf('%02d', (12 + 3 * ((int) $number % 97)) % 97).$number;
        $atelier = 'Atelier Fictif';
        $studio = 'Studio Démonstration';
        $paris = '10 rue de la Simulation, 75001 Paris';
        $lyon = '8 place de l’Exemple, 69002 Lyon';
        if ($sandbox && ($pair = SandboxPair::configured())) {
            [$atelier, $paris] = $pair->company($seller);
            [$studio, $lyon] = $pair->company($buyer);
        }
        if ($incoming) {
            [$seller, $buyer, $atelier, $studio, $paris, $lyon] = [$buyer, $seller, $studio, $atelier, $lyon, $paris];
        }
        $siret = $seller.'0001';
        $sum = 0;
        foreach (str_split($siret) as $index => $digit) {
            $v = $digit * ($index % 2 ? 1 : 2);
            $sum += $v > 9 ? $v - 9 : $v;
        }
        $siret .= (10 - $sum % 10) % 10;
        $amounts = DocumentTotals::compute([
            ['description' => 'Préparation de maquettes de démonstration', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10],
            ['description' => 'Présentation du projet', 'quantity' => 1, 'unit_price' => 70],
        ], 20);

        return new ProInvoice($amounts + [
            'invoice_number' => 'TEST-'.today()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(3))),
            'seller_snapshot' => CommercialIdentity::snapshot([
                'seller_name' => $atelier, 'seller_address' => $paris, 'legal_form' => 'SAS',
                'capital' => 1000, 'siret' => $siret, 'territory' => 'france', 'vat_regime' => 'standard',
                'tva_number' => $vat($seller),
            ]),
            'client_name' => $consumer ? 'Client fictif' : $studio, 'client_address' => $lyon,
            'client_type' => $consumer ? 'individual' : 'business',
            'client_registration_number' => $consumer ? null : $buyer,
            'client_vat_number' => $consumer ? null : $vat($buyer),
            'subject' => 'DÉMONSTRATION — SANS VALEUR COMMERCIALE',
            'tax_rate' => 20, 'currency' => 'EUR', 'operation_type' => 'services',
            'status' => 'sent', 'issued_with_premium' => true, 'finalized_at' => now(),
            'service_date' => today(), 'due_date' => today()->addDays(30),
            'payment_terms' => 'Paiement à 30 jours', 'early_payment_discount' => 'Néant',
        ]);
    }
}
