<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Support\CommercialIdentity;

final class Routing
{
    public const LABELS = [
        'invoice' => 'Facturation électronique B2B', 'consumer' => 'E-reporting des ventes aux particuliers',
        'international' => 'E-reporting international à vérifier', 'public' => 'Secteur public · Chorus Pro',
        'outside' => 'Opération locale hors dispositif', 'review' => 'Situation à préciser',
    ];

    public const COUNTRIES = ['france' => 'FR', 'reunion' => 'RE', 'martinique' => 'MQ',
        'guadeloupe' => 'GP', 'mayotte' => 'YT', 'guyane' => 'GF'];

    public const FOREIGN = [
        'DE' => 'Allemagne', 'AT' => 'Autriche', 'BE' => 'Belgique', 'BG' => 'Bulgarie', 'CA' => 'Canada',
        'CY' => 'Chypre', 'HR' => 'Croatie', 'DK' => 'Danemark', 'ES' => 'Espagne', 'EE' => 'Estonie',
        'US' => 'États-Unis', 'FI' => 'Finlande', 'GR' => 'Grèce', 'HU' => 'Hongrie', 'IE' => 'Irlande',
        'IT' => 'Italie', 'KM' => 'Comores', 'LV' => 'Lettonie', 'LT' => 'Lituanie', 'LU' => 'Luxembourg',
        'MG' => 'Madagascar', 'MT' => 'Malte', 'MA' => 'Maroc', 'MU' => 'Maurice', 'NO' => 'Norvège',
        'NL' => 'Pays-Bas', 'PL' => 'Pologne', 'PT' => 'Portugal', 'RO' => 'Roumanie', 'GB' => 'Royaume-Uni',
        'SK' => 'Slovaquie', 'SI' => 'Slovénie', 'SE' => 'Suède', 'CH' => 'Suisse', 'CZ' => 'Tchéquie',
    ];

    public static function foreignSale(ProInvoice $invoice, array $route): bool
    {
        return $route['route'] === 'international' && $route['destination'] === 'other'
            && ($invoice->seller_snapshot['commercial']['vat_regime'] ?? '') === 'standard'
            && in_array($invoice->operation_type, ['services', 'goods'], true) && $invoice->tax_amount > 0
            && ! $invoice->isCreditNote() && ! $invoice->isDeposit() && (float) $invoice->deposit_deducted === 0.0
            && ($invoice->client_type === 'individual' || (! empty($invoice->seller_snapshot['commercial']['foreign_register'])
                && filled($invoice->client_registration_number) && filled($invoice->client_vat_number)));
    }

    public static function diagnose(ProInvoice $invoice, ?string $destination = null, bool $public = false, ?string $operation = null): array
    {
        $seller = $invoice->seller_snapshot['commercial'] ?? [];
        $origin = $seller['territory'] ?? '';
        $operation ??= $origin;
        $regime = $seller['vat_regime'] ?? '';
        $business = $invoice->client_type === 'business';
        $excluded = ['mayotte', 'guyane'];
        $route = match (true) {
            $public && $business => 'public',
            ! isset(self::COUNTRIES[$origin]) || ! isset(CommercialIdentity::TERRITORIES[$destination])
                || ! isset(CommercialIdentity::REGIMES[$regime])
                || ! in_array($invoice->client_type, ['individual', 'business'], true)
                || ! in_array($invoice->operation_type, ['goods', 'services', 'mixed'], true) => 'review',
            in_array($origin, $excluded, true) => $origin === $destination && $operation === $origin && $regime === 'local' ? 'outside' : 'review',
            ! isset(self::COUNTRIES[$operation]) || in_array($operation, $excluded, true) => 'review',
            $regime === 'exempt' || $regime === 'local' || ($regime === 'reverse' && ! $business) => 'review',
            $destination === 'other' || in_array($destination, $excluded, true) => 'international',
            ! empty($seller['foreign_register']) || $regime === 'eu' => 'review',
            $business => 'invoice',
            default => 'consumer',
        };
        $advice = match ($route) {
            'invoice' => 'Confirmez que le client est assujetti et vérifiez son adresse électronique de facturation dans l’annuaire.',
            'consumer' => 'Préparez les montants par taux de TVA sans transmettre l’identité du particulier.',
            'public' => 'Vérifiez le code de service et la référence d’engagement demandés par l’acheteur public.',
            'outside' => 'Vérifiez que l’opération est entièrement locale et sans TVA française.',
            'international' => 'Confirmez le lieu d’imposition, le régime de TVA et les obligations de déclaration avec votre comptable.',
            default => 'Vérifiez les territoires, la qualité du client et le régime de TVA. Une opération imposable en France peut relever du e-reporting.',
        };
        $collection = in_array($route, ['invoice', 'consumer', 'international'], true)
            && $invoice->operation_type === 'services' && ! $invoice->isCreditNote()
            && ! $invoice->isDeposit() && (float) $invoice->deposit_deducted === 0.0 && (float) $invoice->credited_total === 0.0
            && empty($seller['vat_debits']) && $regime === 'standard' && (float) $invoice->tax_amount > 0;

        return compact('route', 'origin', 'destination', 'operation', 'advice', 'collection', 'public');
    }

    public static function pointsToCheck(ProInvoice $invoice): array
    {
        $commercial = $invoice->seller_snapshot['commercial'] ?? [];
        $notes = [];
        $regime = $commercial['vat_regime'] ?? '';
        $notes[] = match ($regime) {
            'franchise' => 'Franchise en base. Vérifiez la mention d’exonération. L’absence de TVA ne dispense pas à elle seule de la facturation électronique.',
            'reverse' => 'Autoliquidation. Vérifiez les identifiants TVA des deux entreprises et la mention « Autoliquidation ». La TVA est à traiter par le client.',
            'eu' => 'Livraison intracommunautaire. Validez le numéro de TVA du client et les preuves de transport avant de déterminer le traitement fiscal.',
            'exempt' => 'Exonération. Confirmez le fondement de l’exonération et les obligations applicables à cette vente.',
            'standard' => ! empty($commercial['vat_debits']) && $invoice->operation_type !== 'goods'
                ? 'Option pour les débits. Vérifiez la mention sur le document. Aucune déclaration automatique d’encaissement n’est proposée.' : null,
            default => null,
        };
        if ($invoice->operation_type === 'mixed') {
            $notes[] = 'Biens et services sur la même facture. Distinguez par exemple la vente du matériel et sa pose. La ventilation des encaissements reste à vérifier séparément.';
        }
        if ($invoice->isCreditNote() || (float) $invoice->credited_total > 0) {
            $notes[] = 'Avoir. Rapprochez le numéro de la facture initiale et les montants corrigés par taux avant de rectifier la déclaration.';
        }
        if ($invoice->isDeposit() || (float) $invoice->deposit_deducted > 0) {
            $notes[] = 'Acompte. Rapprochez la facture d’acompte et le solde pour éviter de déclarer deux fois le même règlement.';
        }

        return array_values(array_filter($notes));
    }
}
