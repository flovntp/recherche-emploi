<?php

declare(strict_types=1);

namespace App\Tests\Devise;

use App\Devise\SalaireAffiche;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\ConvertisseurFixe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Salaire écrit sur une offre : en euros, en k€ par an, avec le montant de la période s'il n'est pas annuel. Taux fictif. */
final class SalaireAfficheTest extends TestCase
{
    #[DataProvider('salaires')]
    public function testEcritEnEuros(?string $attendu, ?string $texte, ?int $min = null, ?int $max = null, ?string $devise = null): void
    {
        $offre = new Offre('empreinte-fictive', 'Développeur PHP', new \DateTimeImmutable('2026-12-24 08:00:00'));
        $offre->completerAvec(new OffreBrute(source: 'jobicy', idExterne: '1', intitule: 'Développeur PHP', salaireTexte: $texte, salaireMin: $min, salaireMax: $max, salaireDevise: $devise));

        $salaire = (new SalaireAffiche(new ConvertisseurFixe(['USD' => 1.25])))->texte($offre);
        // L'unité est liée au montant par une espace insécable, écrite ici comme une espace pour rester lisible.
        self::assertSame($attendu, null === $salaire ? null : str_replace("\u{A0}", ' ', $salaire));
    }

    /** @return iterable<string, array{0: ?string, 1: ?string, 2?: ?int, 3?: ?int, 4?: ?string}> attendu, texte, min, max, devise */
    public static function salaires(): iterable
    {
        yield 'heure en dollars' => ['≈ 28 – 40 €/h (≈ 51 – 73 k€/an)', '35 – 50 USD/heure (≈ 63 700 – 91 000 USD/an)', 63700, 91000, 'USD'];
        yield 'heure en texte libre' => ['≈ 40 – 60 €/h (≈ 73 – 109 k€/an)', '$50-$75 /hour'];
        yield 'mois en dollars' => ["≈ 2\u{202F}800 – 4\u{202F}000 €/mois (≈ 34 – 48 k€/an)", '$3.5k–$5k/month'];
        yield 'année en dollars' => ['≈ 60 – 76 k€/an', '$75k - $95k'];
        yield 'année en euros' => ['52,5 – 60 k€/an', '52 500 – 60 000 EUR/an', 52500, 60000, 'EUR'];
        yield 'heure en euros' => ['12,5 €/h (≈ 23 k€/an)', '12,50 €/heure'];
        yield 'montant sans texte' => ['50 k€/an', null, 50000];
        yield 'devise enregistrée avant, lue dans le texte' => ['≈ 60 k€/an', '75 000 USD/an', 75000];
        yield 'sans taux' => ['80 000 CAD/an', '80 000 CAD/an', 80000, null, 'CAD'];
        yield 'illisible' => ['Selon profil', 'Selon profil'];
        yield 'sans salaire' => [null, null];
    }

    #[DataProvider('offresSansPeriode')]
    public function testDevineLaPeriodeDesMontantsEnEurosSansPeriode(string $intitule, ?string $description, ?string $texte, ?int $min, ?int $max, string $attendu): void
    {
        $offre = new Offre('empreinte-fictive', $intitule, new \DateTimeImmutable('2026-12-24 08:00:00'));
        $offre->completerAvec(new OffreBrute(source: 'adzuna', idExterne: '1', intitule: $intitule, description: $description, salaireTexte: $texte, salaireMin: $min, salaireMax: $max, salaireDevise: null === $min ? null : 'EUR'));

        $salaire = (new SalaireAffiche(new ConvertisseurFixe(['USD' => 1.25])))->texte($offre);
        self::assertSame($attendu, null === $salaire ? null : str_replace("\u{A0}", ' ', $salaire));
    }

    /** @return iterable<string, array{string, ?string, ?string, ?int, ?int, string}> intitulé, description, texte, min, max, attendu */
    public static function offresSansPeriode(): iterable
    {
        yield 'tarif journalier' => ['Développeur PHP - Freelance', 'Taux journalier (TJM): 510', '510 € brut/an', 510, 510, '510 €/jour (≈ 111 k€/an)'];
        yield 'salaire mensuel' => ['Développeur PHP', null, '2 900 € brut/an', 2900, 2900, "2\u{202F}900 €/mois (≈ 35 k€/an)"];
        yield 'fourchette mensuelle' => ['Développeur PHP', null, null, 3000, 4000, "3\u{202F}000 – 4\u{202F}000 €/mois (≈ 36 – 48 k€/an)"];
        yield 'fourchette annuelle' => ['Développeur PHP', null, null, 10000, 70000, '10 – 70 k€/an'];
        yield 'bas montant resté annuel' => ['Développeur PHP', null, null, 2000, 35000, '2 – 35 k€/an'];
        yield 'temps partiel écrit par an' => ['Développeur PHP', null, '9 000 EUR/an', 9000, 9000, '9 k€/an'];
        yield 'texte seul écrit annuel' => ['Développeur PHP', null, 'Annuel de 9000.0 Euros', null, null, '9 k€/an'];
        yield 'texte seul écrit rémunération annuelle' => ['Développeur PHP', null, 'Rémunération annuelle : 9 000 €', null, null, '9 k€/an'];
        yield 'texte seul écrit brut par an' => ['Développeur PHP', null, '9 000 € brut/an', null, null, '9 k€/an'];
        yield 'texte seul sans indice' => ['Développeur PHP', null, '510 €', null, null, '510 €'];
        yield 'texte seul avec TJM dans l\'intitulé' => ['Développeur PHP - TJM', null, '510 €', null, null, '510 €/jour (≈ 111 k€/an)'];
    }
}
