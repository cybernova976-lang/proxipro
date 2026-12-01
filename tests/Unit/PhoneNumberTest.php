<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

/** Un numéro saisi librement doit devenir le bon numéro international, ou rien. */
class PhoneNumberTest extends TestCase
{
    public function test_numbers_written_the_french_way_get_the_right_dial_code(): void
    {
        $cases = [
            ['06 39 12 34 56', 'Mayotte', '262639123456'],
            // Un membre de Mayotte qui a choisi « France » : le préfixe 0639 suffit.
            ['0639123456', 'France', '262639123456'],
            // Un mobile de métropole chez un membre de Mayotte reste en +33.
            ['06 12 34 56 78', 'Mayotte', '33612345678'],
            ['0692 12 34 56', 'La Réunion', '262692123456'],
            ['0690.12.34.56', 'Guadeloupe', '590690123456'],
            ['0696 12 34 56', 'Martinique', '596696123456'],
            ['0694 12 34 56', 'Guyane', '594694123456'],
            ['06 12 34 56 78', 'France', '33612345678'],
        ];

        foreach ($cases as [$phone, $country, $expected]) {
            $this->assertSame($expected, PhoneNumber::international($phone, $country), $phone.' / '.$country);
        }
    }

    public function test_international_and_foreign_numbers(): void
    {
        $cases = [
            ['+262 639 12 34 56', null, '262639123456'],
            ['0033 6 12 34 56 78', 'Belgique', '33612345678'],
            ['0470 12 34 56', 'Belgique', '32470123456'],
            // En Côte d'Ivoire, le 0 fait partie du numéro.
            ['07 07 12 34 56', 'Côte d\'Ivoire', '2250707123456'],
            ['77 123 45 67', 'Sénégal', '221771234567'],
            // Un mobile italien en 393… n'est pas pris pour l'indicatif 39.
            ['393 123 4567', 'Italie', '393931234567'],
            ['262639123456', 'Mayotte', '262639123456'],
            ['(514) 555-1234', 'Canada', '15145551234'],
        ];

        foreach ($cases as [$phone, $country, $expected]) {
            $this->assertSame($expected, PhoneNumber::international($phone, $country), $phone.' / '.$country);
        }
    }

    public function test_unusable_numbers_give_nothing(): void
    {
        $this->assertNull(PhoneNumber::international(null, 'France'));
        $this->assertNull(PhoneNumber::international('   ', 'France'));
        $this->assertNull(PhoneNumber::international('pas de numéro', 'France'));
        $this->assertNull(PhoneNumber::international('0612', 'France'));
        $this->assertNull(PhoneNumber::international('0612345678', 'Atlantide'));
        $this->assertNull(PhoneNumber::international('+1234567890123456', null));
        $this->assertSame('56', PhoneNumber::lastDigits('262639123456'));
    }
}
