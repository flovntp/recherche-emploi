<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\FiltreOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\TriOffres;
use App\Tests\Support\BaseDeDonneesTestCase;

/** Le tri de la liste des offres : l'énumération, le filtre, et l'ordre rendu par le dépôt. */
final class TriOffresTest extends BaseDeDonneesTestCase
{
    private function a(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    private function offreBrute(string $id, ?string $publieeLe = null, ?int $salaireMin = null, ?int $salaireMax = null): OffreBrute
    {
        return new OffreBrute(
            source: 'jobicy',
            idExterne: $id,
            intitule: 'Offre '.$id,
            entreprise: 'Acme',
            remote: true,
            publieeLe: null === $publieeLe ? null : $this->a($publieeLe),
            salaireMin: $salaireMin,
            salaireMax: $salaireMax,
            salaireDevise: null === $salaireMin && null === $salaireMax ? null : 'EUR',
        );
    }

    /** @param list<OffreBrute> $brutes */
    private function enregistrer(array $brutes, string $vueLe): void
    {
        $this->enregistreur()->enregistrerLot($brutes, $this->a($vueLe));
    }

    /** @return list<string> les identifiants des offres, dans l'ordre rendu */
    private function ordre(TriOffres $tri): array
    {
        $filtre = new FiltreOffres();
        $filtre->tri = $tri;

        return array_map(static fn (Offre $o): string => substr($o->getIntitule(), \strlen('Offre ')), $this->offres()->rechercher($filtre, null));
    }

    public function testLesValeursEtLesLibellesDuTri(): void
    {
        self::assertSame(['ajout', 'annonce', 'salaire'], array_map(static fn (TriOffres $t): string => $t->value, TriOffres::cases()));
        self::assertSame('Date d\'ajout', TriOffres::Ajout->libelle());
        self::assertSame('Date de l\'annonce', TriOffres::Annonce->libelle());
        self::assertSame('Salaire', TriOffres::Salaire->libelle());
    }

    public function testUneValeurInconnueNEstPasUnTri(): void
    {
        self::assertNull(TriOffres::tryFrom('n-importe-quoi'));
    }

    public function testLeFiltreTrieParDateDAjoutParDefautSansCompterDansLaPastille(): void
    {
        $filtre = new FiltreOffres();
        self::assertSame(TriOffres::Ajout, $filtre->tri);

        $filtre->tri = TriOffres::Salaire;

        self::assertSame(0, $filtre->nombreActifs());
    }

    public function testParDateDAjoutLesPlusRecemmentVuesViennentEnPremierPuisLIdentifiantDecroissant(): void
    {
        $this->enregistrer([$this->offreBrute('ancienne', '2026-12-26 08:00:00')], '2026-12-20 08:00:00');
        $this->enregistrer([$this->offreBrute('b', '2026-12-01 08:00:00'), $this->offreBrute('c', '2026-12-02 08:00:00')], '2026-12-24 12:00:00');

        // « c » et « b » sont vues en même temps : la dernière enregistrée d'abord. L'annonce la plus récente ne compte pas ici.
        self::assertSame(['c', 'b', 'ancienne'], $this->ordre(TriOffres::Ajout));
    }

    public function testParDateDeLAnnonceLaPlusRecenteVientEnPremierEtADefautLaPremiereVue(): void
    {
        $this->enregistrer([$this->offreBrute('sans-date')], '2026-12-20 08:00:00');
        $this->enregistrer([$this->offreBrute('recente', '2026-12-23 08:00:00'), $this->offreBrute('vieille', '2026-12-10 08:00:00')], '2026-12-24 12:00:00');

        self::assertSame(['recente', 'sans-date', 'vieille'], $this->ordre(TriOffres::Annonce));
    }

    public function testParSalaireLesOffresSansSalaireVontALaFinMemeSiEllesSontLesPlusRecentes(): void
    {
        $this->enregistrer([$this->offreBrute('bas', null, 40000, 45000), $this->offreBrute('haut', null, 80000, 90000)], '2026-12-20 08:00:00');
        $this->enregistrer([$this->offreBrute('sans')], '2026-12-24 12:00:00');

        $ordre = $this->ordre(TriOffres::Salaire);

        self::assertCount(3, $ordre);
        self::assertSame('sans', $ordre[2]);
        self::assertSame('sans', $this->ordre(TriOffres::Ajout)[0], 'par date d\'ajout, elle serait la première');
    }
}
