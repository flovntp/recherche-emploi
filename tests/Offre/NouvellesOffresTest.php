<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\FiltreOffres;
use App\Offre\Offre;
use App\Offre\SuiviVisites;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;

final class NouvellesOffresTest extends BaseDeDonneesTestCase
{
    private function a(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    private function nombreDeNouvelles(?\DateTimeImmutable $reference): int
    {
        return count(array_filter($this->offres()->rechercher(new FiltreOffres(), null), static fn (Offre $o): bool => $o->estNouvelle($reference)));
    }

    public function testUneOffreExpireeNEstPasNouvelle(): void
    {
        $offre = $this->enregistreur()->enregistrerLot([self::brute(id: '1')], $this->a('2026-12-24 08:00:00'))->offres[0];
        self::assertTrue($offre->estNouvelle(null));

        $offre->setExpiree(true);

        self::assertFalse($offre->estNouvelle(null));
    }

    public function testPremiereVisiteToutEstNouveau(): void
    {
        $visites = new SuiviVisites(Montage::stockReglages());

        self::assertNull($visites->ouvrirListe($this->a('2026-12-24 08:00:00')));
    }

    public function testRechargerNeFaitPasDisparaitreLesNouvelles(): void
    {
        $visites = new SuiviVisites(Montage::stockReglages());
        $visites->ouvrirListe($this->a('2026-12-24 08:00:00'));

        self::assertNull($visites->ouvrirListe($this->a('2026-12-24 08:10:00')), 'même visite : la référence ne bouge pas');
    }

    public function testNouvelleVisiteApresUnePause(): void
    {
        $visites = new SuiviVisites(Montage::stockReglages());
        $visites->ouvrirListe($this->a('2026-12-24 08:00:00'));
        $visites->ouvrirListe($this->a('2026-12-24 08:10:00'));

        $reference = $visites->ouvrirListe($this->a('2026-12-24 14:00:00'));

        self::assertSame('2026-12-24 08:10:00', $reference?->format('Y-m-d H:i:s'), 'la visite précédente s\'est terminée à 08:10');
    }

    public function testLesOffresVuesAvantLaVisiteNeSontPlusNouvelles(): void
    {
        $this->enregistreur()->enregistrer([self::brute(id: '1')], $this->a('2026-12-24 08:00:00'));
        $this->enregistreur()->enregistrer([self::brute(id: '2', intitule: 'Consultant Symfony')], $this->a('2026-12-24 12:00:00'));
        $reference = $this->a('2026-12-24 10:00:00');

        self::assertSame(1, $this->nombreDeNouvelles($reference));
        self::assertSame(2, $this->nombreDeNouvelles(null));

        $filtre = new FiltreOffres();
        $filtre->nouvellesSeulement = true;
        $offres = $this->offres()->rechercher($filtre, $reference);
        self::assertCount(1, $offres);
        self::assertSame('Consultant Symfony', $offres[0]->getIntitule());
    }

    public function testUneOffreDejaVueResteAncienneApresUneNouvelleExecution(): void
    {
        $this->enregistreur()->enregistrer([self::brute(id: '1')], $this->a('2026-12-24 08:00:00'));
        $this->enregistreur()->enregistrer([self::brute(id: '1')], $this->a('2026-12-24 12:00:00'));

        self::assertSame(0, $this->nombreDeNouvelles($this->a('2026-12-24 10:00:00')));
    }

    public function testFiltresTexteSourceContratEtLieu(): void
    {
        $this->enregistreur()->enregistrer([
            self::brute('adzuna', '1', 'Développeur PHP', 'Acme', null, true),
            self::brute('france_travail', '2', 'Consultant Symfony', 'Globex', 'Exempleville', false),
        ], $this->a('2026-12-24 08:00:00'));

        $filtre = new FiltreOffres();
        $filtre->texte = 'globex';
        self::assertSame(['Consultant Symfony'], array_map(static fn ($o): string => $o->getIntitule(), $this->offres()->rechercher($filtre, null)));

        $filtre = new FiltreOffres();
        $filtre->source = 'adzuna';
        self::assertSame(['Développeur PHP'], array_map(static fn ($o): string => $o->getIntitule(), $this->offres()->rechercher($filtre, null)));

        $filtre = new FiltreOffres();
        $filtre->lieu = FiltreOffres::LIEU_ZONE;
        self::assertCount(1, $this->offres()->rechercher($filtre, null));
        $filtre->lieu = FiltreOffres::LIEU_REMOTE;
        self::assertSame(['Développeur PHP'], array_map(static fn ($o): string => $o->getIntitule(), $this->offres()->rechercher($filtre, null)));

        $filtre = new FiltreOffres();
        $filtre->contrat = 'CDI';
        self::assertSame([], $this->offres()->rechercher($filtre, null));
    }
}
