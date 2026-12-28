<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\SalaireAnnuel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Salaires en texte libre : les formats relevés chez Remotive, et ceux qu'une page web peut donner. */
final class SalaireAnnuelTest extends TestCase
{
    #[DataProvider('textes')]
    public function testLitUnTexteLibre(string $texte, ?int $min, ?int $max, ?string $devise, ?string $periode = null): void
    {
        self::assertEquals(new SalaireAnnuel($min, $max, $devise, $periode), SalaireAnnuel::lire($texte));
    }

    /** @return iterable<string, array{0: string, 1: ?int, 2: ?int, 3: ?string, 4?: string}> */
    public static function textes(): iterable
    {
        yield 'milliers' => ['$75k - $95k', 75000, 95000, 'USD'];
        yield 'décimale à virgule' => ['$35,3k- $52k', 35300, 52000, 'USD'];
        yield 'à l\'heure' => ['$14 - $20/hour', 25480, 36400, 'USD', 'hourly'];
        yield 'au mois' => ['$3.5k–$5k/month', 42000, 60000, 'USD', 'monthly'];
        yield 'mot devant' => ['OTE $25k - $35k', 25000, 35000, 'USD'];
        yield 'espace avant la période' => ['$50-$75 /hour', 91000, 136500, 'USD', 'hourly'];
        yield 'k commun' => ['50-60 k€', 50000, 60000, 'EUR'];
        yield 'code collé au k' => ['60kUSD', 60000, 60000, 'USD'];
        yield 'code après' => ['50k-60k EUR', 50000, 60000, 'EUR'];
        yield 'virgule de milliers' => ['$120,000 - $150,000 a year', 120000, 150000, 'USD'];
        yield 'montant seul' => ['£80k', 80000, 80000, 'GBP'];
        yield 'en français' => ['45 000 € à 55 000 € par an', 45000, 55000, 'EUR'];
        yield 'code prioritaire sur le symbole' => ['$80k CAD', 80000, 80000, 'CAD'];
        yield 'dollar canadien' => ['CA$80k - CA$96k', 80000, 96000, 'CAD'];
        yield 'deux montants sans fourchette' => ['$100k + 401k', null, null, null];
        yield 'autre dollar' => ['HK$80k', null, null, null];
        yield 'sans devise' => ['Selon profil, 5 ans d\'expérience', null, null, null];
        yield 'sans montant' => ['Competitive ($)', null, null, null];
        yield 'vide' => ['', null, null, null];
    }
}
