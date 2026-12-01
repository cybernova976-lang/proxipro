<?php

namespace App\Support;

/**
 * Numéro de téléphone saisi librement par un membre (« 06 39 12 34 56 »,
 * « +262 639… ») ramené au format international attendu par un service SMS :
 * indicatif puis numéro, chiffres seuls (« 262639123456 »). Le pays du membre
 * donne l'indicatif quand le numéro est écrit à la française. Si le numéro
 * n'est pas exploitable, rien n'est renvoyé : on n'envoie pas de SMS au hasard.
 */
final class PhoneNumber
{
    /** Indicatifs des pays proposés à l'inscription (config/locations.php). */
    private const DIAL_CODES = [
        'France' => '33', 'Mayotte' => '262', 'La Réunion' => '262', 'Guadeloupe' => '590',
        'Martinique' => '596', 'Guyane' => '594', 'Algérie' => '213', 'Allemagne' => '49',
        'Autriche' => '43', 'Belgique' => '32', 'Bénin' => '229', 'Bulgarie' => '359',
        'Burkina Faso' => '226', 'Burundi' => '257', 'Cameroun' => '237', 'Canada' => '1',
        'Chypre' => '357', 'Comores' => '269', 'Côte d\'Ivoire' => '225', 'Croatie' => '385',
        'Djibouti' => '253', 'Espagne' => '34', 'Estonie' => '372', 'Finlande' => '358',
        'Gabon' => '241', 'Grèce' => '30', 'Guinée' => '224', 'Guinée équatoriale' => '240',
        'Irlande' => '353', 'Italie' => '39', 'Lettonie' => '371', 'Lituanie' => '370',
        'Luxembourg' => '352', 'Madagascar' => '261', 'Mali' => '223', 'Malte' => '356',
        'Maroc' => '212', 'Maurice' => '230', 'Mauritanie' => '222', 'Monaco' => '377',
        'Niger' => '227', 'Pays-Bas' => '31', 'Portugal' => '351', 'République centrafricaine' => '236',
        'République démocratique du Congo' => '243', 'République du Congo' => '242', 'Rwanda' => '250',
        'Sénégal' => '221', 'Seychelles' => '248', 'Slovaquie' => '421', 'Slovénie' => '386',
        'Suisse' => '41', 'Tchad' => '235', 'Togo' => '228', 'Tunisie' => '216',
    ];

    /** Pays où le 0 initial fait partie du numéro et se garde à l'international. */
    private const ZERO_IS_PART_OF_NUMBER = ['225', '229', '242'];

    /**
     * Numéros français à dix chiffres des départements d'outre-mer : leur indicatif
     * ne dépend pas du pays choisi à l'inscription (un membre de Mayotte peut avoir choisi « France »).
     */
    private const FRENCH_OVERSEAS_PREFIXES = [
        '0639' => '262', '0269' => '262', '0692' => '262', '0693' => '262', '0262' => '262',
        '0690' => '590', '0691' => '590', '0590' => '590',
        '0696' => '596', '0697' => '596', '0596' => '596',
        '0694' => '594', '0594' => '594',
    ];

    private const FRENCH_AREA = ['33', '262', '590', '596', '594'];

    /** @return array<string, string> indicatif de chaque pays proposé à l'inscription */
    public static function dialCodes(): array
    {
        return self::DIAL_CODES;
    }

    public static function international(?string $phone, ?string $country): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw);
        if (str_starts_with($raw, '+')) {
            $number = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $number = substr($digits, 2);
        } else {
            $number = self::fromNational($digits, self::DIAL_CODES[(string) $country] ?? null);
        }

        // Norme E.164 : 15 chiffres au plus, indicatif compris.
        return $number !== null && strlen($number) >= 8 && strlen($number) <= 15 ? $number : null;
    }

    /** Les deux derniers chiffres, seuls montrés à l'écran pour reconnaître son numéro. */
    public static function lastDigits(string $international): string
    {
        return substr($international, -2);
    }

    private static function fromNational(string $digits, ?string $dialCode): ?string
    {
        if ($dialCode === null) {
            return null;
        }

        // Numéro français à dix chiffres : outre-mer selon son préfixe, sinon métropole (+33).
        if (in_array($dialCode, self::FRENCH_AREA, true) && strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return (self::FRENCH_OVERSEAS_PREFIXES[substr($digits, 0, 4)] ?? '33').substr($digits, 1);
        }

        // Déjà écrit avec l'indicatif, sans le « + » (un indicatif court demande un numéro plus long,
        // pour ne pas confondre un mobile italien en 39… avec l'indicatif 39).
        $minimum = strlen($dialCode) + (strlen($dialCode) <= 2 ? 9 : 8);
        if (str_starts_with($digits, $dialCode) && strlen($digits) >= $minimum) {
            return $digits;
        }

        if (str_starts_with($digits, '0') && ! in_array($dialCode, self::ZERO_IS_PART_OF_NUMBER, true)) {
            $digits = substr($digits, 1);
        }

        return $digits === '' ? null : $dialCode.$digits;
    }
}
