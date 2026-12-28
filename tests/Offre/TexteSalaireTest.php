<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Source\TexteSalaire;
use PHPUnit\Framework\TestCase;

final class TexteSalaireTest extends TestCase
{
    public function testUnSalaireHoraireEstRameneALAnneeEtGardeSaValeurDOrigine(): void
    {
        self::assertSame(63700, TexteSalaire::versAnnuel(35, 'hourly'));
        self::assertSame(91000, TexteSalaire::versAnnuel('50', 'hourly'));
        self::assertSame("35 – 50 USD/heure (≈ 63\u{202F}700 – 91\u{202F}000 USD/an)", TexteSalaire::depuisPeriode(35, 50, 'USD', 'hourly'));
    }

    public function testUnSalaireMensuelEstMultipliePar12(): void
    {
        self::assertSame(24000, TexteSalaire::versAnnuel(2000, 'monthly'));
    }

    public function testUnSalaireAnnuelOuSansPeriodeResteTelQuel(): void
    {
        self::assertSame(50000, TexteSalaire::versAnnuel(50000, 'annual'));
        self::assertSame(50000, TexteSalaire::versAnnuel(50000, null));
        self::assertSame("50\u{202F}000 – 60\u{202F}000 EUR/an", TexteSalaire::depuisPeriode(50000, 60000, 'EUR', 'annual'));
    }

    public function testSansMontantIlNYARien(): void
    {
        self::assertNull(TexteSalaire::versAnnuel(null, 'hourly'));
        self::assertNull(TexteSalaire::depuisPeriode(null, null, 'USD', 'hourly'));
        self::assertSame('CAD', TexteSalaire::devise(' cad '));
        self::assertNull(TexteSalaire::devise('$'));
        self::assertNull(TexteSalaire::devise(null));
    }
}
