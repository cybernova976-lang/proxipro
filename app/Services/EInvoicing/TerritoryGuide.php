<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Support\CommercialIdentity;

final class TerritoryGuide
{
    private const EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    public static function fields(): array
    {
        $places = CommercialIdentity::TERRITORIES;
        $europe = array_intersect_key(Routing::FOREIGN, array_flip(self::EU));

        return [
            'origin' => ['Où est établi le vendeur ?', $places],
            'client' => ['Qui achète ?', ['business' => 'Entreprise assujettie', 'individual' => 'Particulier ou non-assujetti',
                'public' => 'Acheteur public français', 'unknown' => 'À préciser']],
            'destination' => ['Où est établi le client ?', $places + $europe + Routing::FOREIGN],
            'type' => ['Que vendez-vous ?', ['services' => 'Une prestation de services', 'goods' => 'Des biens', 'mixed' => 'Des biens et des services']],
            'operation' => ['Quel est le lieu fiscal de l’opération ?', ['unknown' => 'Je ne sais pas encore'] + $places],
            'regime' => ['Quel régime appliquez-vous à la vente ?', ['unknown' => 'À confirmer'] + CommercialIdentity::REGIMES],
        ];
    }

    /** Educational preview only. Never persist this example or use it to authorize an exchange. */
    public static function explain(array $data): array
    {
        ['origin' => $origin, 'destination' => $country, 'client' => $client,
            'type' => $type, 'operation' => $place, 'regime' => $regime] = $data;
        $destination = isset(Routing::FOREIGN[$country]) ? 'other' : $country;
        $europe = in_array($country, self::EU, true);
        $local = ['mayotte', 'guyane'];
        $example = new ProInvoice;
        $example->seller_snapshot = ['commercial' => ['territory' => $origin, 'vat_regime' => $regime]];
        $example->operation_type = $type;
        $example->client_type = $client === 'public' ? 'business' : $client;
        $public = $client === 'public' && $destination !== 'other';
        $diagnosis = Routing::diagnose($example, $destination, $public, $place);
        $route = $diagnosis['route'];
        $notes = Routing::pointsToCheck($example);
        if ((! $public && ($place === 'unknown' || $client === 'public'))
            || ($regime === 'eu' && (! $europe || $client !== 'business' || $type !== 'goods'))
            || ($origin === 'other' && ! $public)) {
            $route = 'review';
        }
        $title = match ($route) {
            'international' => 'Transmission des données de vente à vérifier',
            'review' => 'Vérifications nécessaires avant de facturer',
            default => Routing::LABELS[$route],
        };
        $explanation = match ($route) {
            'invoice' => 'En principe, votre plateforme agréée remet la facture à celle de votre client. Un simple PDF joint à un e-mail ne suffit pas pour ce circuit.',
            'consumer' => 'Vous remettez son justificatif au client. Les données de vente destinées à l’administration sont déclarées séparément via la plateforme.',
            'international' => 'Vérifiez si les données de cette opération doivent être déclarées par e-reporting. La remise de la facture au client suit un circuit distinct.',
            'public' => 'Pour un marché public français, préparez le dépôt via Chorus Pro et vérifiez les références du marché.',
            'outside' => 'Dans ce cas entièrement local, la réforme française ne vous impose en principe pas ce circuit électronique. Conservez vos justificatifs.',
            default => 'Le pays du client seul ne permet pas de décider. Faites confirmer le traitement de cette opération avant de choisir un circuit.',
        };
        if ($route !== 'review') {
            $notes[] = $diagnosis['advice'];
        }
        if ($client === 'unknown') {
            $notes[] = 'Demandez au client sous quel statut il achète et s’il est assujetti à la TVA.';
        }
        if ($place === 'unknown' || $regime === 'unknown') {
            $notes[] = 'Précisez le lieu d’imposition et le régime applicable avec votre comptable. Ils peuvent différer du lieu de livraison.';
        }
        if ($europe) {
            $notes[] = $client === 'business'
                ? 'Client établi dans l’Union européenne. Contrôlez les identifiants TVA dans VIES et conservez le résultat. Vérifiez le territoire fiscal exact.'
                : 'Pour un particulier dans l’Union européenne, vérifiez le pays de taxation et, le cas échéant, le guichet unique de TVA (OSS).';
        } elseif ($destination === 'other') {
            $notes[] = 'Vérifiez les obligations du pays du client et, pour les marchandises, les justificatifs douaniers.';
        }
        if (in_array($origin, $local, true) && $route !== 'outside' && ! $public) {
            $notes[] = $type === 'services' && $client === 'business' && in_array($destination, ['france', 'reunion', 'martinique', 'guadeloupe'], true)
                ? 'Pour cette prestation, la FAQ de la DGFiP prévoit en principe une déclaration d’acquisition par le client assujetti. Vérifiez les conditions de la prestation.'
                : 'Le fournisseur est en principe hors champ. Certaines opérations imposables en France peuvent toutefois exiger un e-reporting.';
        }
        if ($regime === 'standard' && $type === 'services' && in_array($route, ['invoice', 'consumer', 'international'], true)) {
            $notes[] = 'Si la TVA est exigible à l’encaissement, vérifiez aussi les données de paiement à transmettre.';
        }

        return compact('route', 'title', 'explanation', 'notes', 'europe');
    }
}
