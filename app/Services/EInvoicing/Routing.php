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
            $regime === 'exempt' || $regime === 'local' => 'review',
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
            && $invoice->operation_type !== 'goods' && ! $invoice->isCreditNote()
            && empty($seller['vat_debits']) && $regime === 'standard' && (float) $invoice->tax_amount > 0;

        return compact('route', 'origin', 'destination', 'operation', 'advice', 'collection', 'public');
    }
}
