<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\AdressesInterdites;
use PHPUnit\Framework\TestCase;

final class AdressesInterditesTest extends TestCase
{
    private static function regle(string $domaine): string
    {
        return 'WebFetch(domain:'.$domaine.')';
    }

    private static function reglesDeLaListe(): string
    {
        return implode(',', array_map(self::regle(...), AdressesInterdites::DOMAINES));
    }

    public function testLaListeNeContientQueDesDomainesNonVides(): void
    {
        self::assertNotEmpty(AdressesInterdites::DOMAINES);
        foreach (AdressesInterdites::DOMAINES as $domaine) {
            self::assertMatchesRegularExpression('/^[a-z0-9.*-]+$/D', $domaine);
        }
    }

    public function testAdresseVideDonneSeulementLaListe(): void
    {
        self::assertSame(self::reglesDeLaListe(), AdressesInterdites::regles(''));
    }

    public function testLHoteDeLAppliEstAjouteEnDernier(): void
    {
        $regles = AdressesInterdites::regles('https://emploi.exemple.test');

        self::assertSame(self::reglesDeLaListe().','.self::regle('emploi.exemple.test'), $regles);
    }

    public function testUnHoteDejaCouvertNEstPasRepete(): void
    {
        $regles = AdressesInterdites::regles('http://'.AdressesInterdites::DOMAINES[0].'/chemin');

        self::assertSame(self::reglesDeLaListe(), $regles);
        self::assertSame(1, substr_count($regles, self::regle(AdressesInterdites::DOMAINES[0])));
    }

    public function testUnHoteBizarreEstIgnore(): void
    {
        foreach (['https://exemple,test', 'https://exemple.test)', 'https://exe(mple.test', 'pas une adresse', 'https://Exemple_test'] as $adresse) {
            self::assertSame(self::reglesDeLaListe(), AdressesInterdites::regles($adresse), $adresse);
        }
    }
}
