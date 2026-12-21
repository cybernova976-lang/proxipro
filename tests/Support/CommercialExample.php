<?php

namespace Tests\Support;

use App\Support\CommercialIdentity;

final class CommercialExample
{
    public static function fields(): array
    {
        return [
            'seller_name' => 'Atelier Test', 'seller_address' => '1 rue du test', 'legal_form' => 'EI',
            'siret' => '73282932000074', 'territory' => 'france', 'vat_regime' => 'standard',
            'tva_number' => 'FR44732829320', 'client_type' => 'individual', 'client_address' => '1 rue du Client',
        ];
    }

    public static function snapshot(): array
    {
        return CommercialIdentity::snapshot(self::fields());
    }
}
