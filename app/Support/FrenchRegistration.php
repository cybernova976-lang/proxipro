<?php

namespace App\Support;

final class FrenchRegistration
{
    /** Contrôle de saisie uniquement. L'existence est vérifiée séparément dans l'annuaire. */
    public static function valid(string $id): bool
    {
        if (! preg_match('/^[0-9]{9}(?:[0-9]{5})?$/D', $id) || str_starts_with($id, '000000000')) {
            return false;
        }
        if (! self::check(substr($id, 0, 9))) {
            return false;
        }

        return strlen($id) === 9 || ($id !== substr($id, 0, 9).'00000' && (self::check($id)
            || (str_starts_with($id, '356000000') && array_sum(str_split($id)) % 5 === 0)));
    }

    private static function check(string $id): bool
    {
        $sum = 0;
        foreach (str_split(strrev($id)) as $i => $digit) {
            $value = (int) $digit * (1 + $i % 2);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
