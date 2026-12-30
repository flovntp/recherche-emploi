<?php

declare(strict_types=1);

namespace App\Tests\Devise;

use App\Devise\TriSalaire;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\ConvertisseurFixe;
use PHPUnit\Framework\TestCase;

/** Tri des offres par salaire annuel en euros, du plus haut au plus bas. Taux fictif : 1 EUR = 1,25 USD. */
final class TriSalaireTest extends TestCase
{
    private function offre(string $intitule, ?int $min = null, ?int $max = null, ?string $devise = 'EUR', ?string $texte = null): Offre
    {
        $offre = new Offre('empreinte-'.$intitule, $intitule, new \DateTimeImmutable('2026-12-24 08:00:00'));
        $offre->completerAvec(new OffreBrute(source: 'jobicy', idExterne: $intitule, intitule: $intitule, salaireTexte: $texte, salaireMin: $min, salaireMax: $max, salaireDevise: null === $min && null === $max ? null : $devise));

        return $offre;
    }

    /** @param list<Offre> $offres @return list<string> */
    private function intitules(array $offres): array
    {
        $tri = new TriSalaire(new ConvertisseurFixe(['USD' => 1.25]));

        return array_map(static fn (Offre $o): string => $o->getIntitule(), $tri->trier($offres));
    }

    public function testLeHautDeFourchetteLePlusEleveVientEnPremier(): void
    {
        $offres = [$this->offre('B', 50000, 60000), $this->offre('A', 70000, 90000), $this->offre('C', 40000, 75000)];

        self::assertSame(['A', 'C', 'B'], $this->intitules($offres));
    }

    public function testAEgaliteDeHautLeBasDeFourchetteLePlusEleveGagne(): void
    {
        $offres = [$this->offre('B', 50000, 80000), $this->offre('A', 60000, 80000)];

        self::assertSame(['A', 'B'], $this->intitules($offres));
    }

    public function testAEgaliteTotaleOnGardeLOrdreRecu(): void
    {
        $offres = [$this->offre('C', 60000, 80000), $this->offre('A', 60000, 80000), $this->offre('B', 60000, 80000)];

        self::assertSame(['C', 'A', 'B'], $this->intitules($offres));
    }

    public function testLesMontantsSontComparesEnEurosEtNonDansLeurDevise(): void
    {
        // 100 000 USD = 80 000 EUR : moins que 90 000 EUR, bien que le nombre soit plus grand.
        $offres = [$this->offre('Dollars', 100000, 100000, 'USD'), $this->offre('Euros', 90000, 90000)];

        self::assertSame(['Euros', 'Dollars'], $this->intitules($offres));
    }

    public function testLesOffresSansMontantLisibleVontALaFinDansLOrdreRecu(): void
    {
        $offres = [$this->offre('Sans1'), $this->offre('Bas', 40000, 45000), $this->offre('Libre', null, null, null, 'Selon profil'), $this->offre('Haut', 80000, 90000)];

        self::assertSame(['Haut', 'Bas', 'Sans1', 'Libre'], $this->intitules($offres));
    }

    public function testUneDeviseSansTauxVaALaFinDansLOrdreRecu(): void
    {
        $offres = [$this->offre('Inconnue', 500000, 600000, 'CAD'), $this->offre('Euros', 40000, 45000), $this->offre('Dollars', 60000, 70000, 'USD'), $this->offre('Inconnue2', 900000, 900000, 'CAD')];

        self::assertSame(['Dollars', 'Euros', 'Inconnue', 'Inconnue2'], $this->intitules($offres));
    }

    public function testUneListeVideResteVide(): void
    {
        self::assertSame([], $this->intitules([]));
    }

    public function testLeSalaireLuDansLeTexteLibreCompte(): void
    {
        $offres = [$this->offre('Enregistre', 50000, 60000), $this->offre('Texte', null, null, null, '$75k - $95k')];

        // 95 000 USD = 76 000 EUR.
        self::assertSame(['Texte', 'Enregistre'], $this->intitules($offres));
    }
}
