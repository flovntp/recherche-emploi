<?php

declare(strict_types=1);

namespace App\Tests\Export;

use App\Candidature\CandidatureRepository;
use App\Candidature\StatutCandidature;
use App\Evenement\Evenement;
use App\Evenement\EvenementBrut;
use App\Evenement\TypeEvenement;
use App\Export\LigneDemarche;
use App\Export\Periode;
use App\Export\RassembleurDemarches;
use App\Export\Recapitulatif;
use App\Export\RubriqueExport;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Candidatures;
use Symfony\Component\Clock\MockClock;

/** Ce qui entre dans l'export : candidatures, relances, entretiens et événements d'une période. Données fictives. */
final class RassembleurDemarchesTest extends BaseDeDonneesTestCase
{
    private function rassembleur(): RassembleurDemarches
    {
        return new RassembleurDemarches(
            new CandidatureRepository(self::getContainer()->get('doctrine')),
            $this->evenements(),
            new MockClock('2026-12-15 10:00:00'),
        );
    }

    private function decembre(): Periode
    {
        return Periode::depuis('perso', '2026-12-01', '2026-12-31', new \DateTimeImmutable('2026-12-15 10:00:00'));
    }

    private function ajouter(StatutCandidature $statut, ?string $envoi = null, ?string $relance = null, ?string $entretien = null, string $entreprise = 'Acme'): void
    {
        $this->em->persist(Candidatures::creer($statut, $envoi, $relance, $entretien, $entreprise));
        $this->em->flush();
    }

    private function ajouterEvenement(string $id, string $date, bool $suivi): void
    {
        $evenement = new Evenement(new EvenementBrut('france_travail', $id, 'Salon '.$id, TypeEvenement::Salon, new \DateTimeImmutable($date), 'Lille', 'https://exemple.test/'.$id));
        $evenement->setSuivi($suivi);
        $this->em->persist($evenement);
        $this->em->flush();
    }

    /** @param list<RubriqueExport>|null $rubriques */
    private function rassembler(?array $rubriques = null): Recapitulatif
    {
        return $this->rassembleur()->rassembler($this->decembre(), $rubriques ?? RubriqueExport::cases());
    }

    /** @return list<LigneDemarche> */
    private function lignesDe(Recapitulatif $recapitulatif, RubriqueExport $rubrique): array
    {
        return array_values(array_filter($recapitulatif->lignes(), static fn (LigneDemarche $l): bool => $l->rubrique === $rubrique));
    }

    public function testLesLibellesDesRubriquesSontCeuxDeLaPage(): void
    {
        self::assertSame('Candidatures envoyées', RubriqueExport::Candidatures->libelle());
        self::assertSame('Relances prévues', RubriqueExport::Relances->libelle());
        self::assertSame('Entretiens', RubriqueExport::Entretiens->libelle());
        self::assertSame('Événements suivis', RubriqueExport::Evenements->libelle());
    }

    public function testUneCandidatureEnvoyeeDansLaPeriodeEstRetenue(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-10', entreprise: 'Fictiva');

        $lignes = $this->lignesDe($this->rassembler(), RubriqueExport::Candidatures);

        self::assertCount(1, $lignes);
        self::assertSame('Fictiva', $lignes[0]->entreprise);
        self::assertSame('Architecte IA', $lignes[0]->intitule);
        self::assertEquals(new \DateTimeImmutable('2026-12-10'), $lignes[0]->date);
        self::assertFalse($lignes[0]->avecHeure);
    }

    public function testLePremierEtLeDernierJourDeLaPeriodeSontInclus(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-01', entreprise: 'Premier');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-31', entreprise: 'Dernier');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-11-30', entreprise: 'Avant');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2027-01-01', entreprise: 'Apres');

        $recapitulatif = $this->rassembler([RubriqueExport::Candidatures]);

        self::assertSame(['Premier', 'Dernier'], array_map(static fn (LigneDemarche $l): string => $l->entreprise, $recapitulatif->lignes()));
    }

    public function testUneCandidatureAEnvoyerEstExclueMemeAvecUneDateDEnvoi(): void
    {
        $this->ajouter(StatutCandidature::AEnvoyer, envoi: '2026-12-10');

        self::assertSame(0, $this->rassembler()->nombre(RubriqueExport::Candidatures));
    }

    public function testUneEnvoyeeSansDateEstExclueMaisCompteeApart(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, entreprise: 'Sans date');
        $this->ajouter(StatutCandidature::Contactee, entreprise: 'Sans date non plus');
        $this->ajouter(StatutCandidature::AEnvoyer, entreprise: 'Pas encore');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-10', entreprise: 'Datée');

        self::assertSame(1, $this->rassembler()->nombre(RubriqueExport::Candidatures));
        self::assertSame(2, $this->rassembleur()->envoyeesSansDate());
    }

    public function testUneRelanceEstRetenueSaufPourUneCandidatureRefusee(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-01', relance: '2026-12-12', entreprise: 'Active');
        $this->ajouter(StatutCandidature::Refusee, envoi: '2026-12-01', relance: '2026-12-12', entreprise: 'Refusée');

        $lignes = $this->lignesDe($this->rassembler(), RubriqueExport::Relances);

        self::assertCount(1, $lignes);
        self::assertSame('Active', $lignes[0]->entreprise);
    }

    public function testUnEntretienLeDernierJourALaFinDeLaJourneeEstInclu(): void
    {
        $this->ajouter(StatutCandidature::EntretienRh, envoi: '2026-12-01', entretien: '2026-12-31 18:00', entreprise: 'Tard');
        $this->ajouter(StatutCandidature::EntretienRh, envoi: '2026-12-01', entretien: '2027-01-01 09:00', entreprise: 'Lendemain');

        $lignes = $this->lignesDe($this->rassembler(), RubriqueExport::Entretiens);

        self::assertCount(1, $lignes);
        self::assertSame('Tard', $lignes[0]->entreprise);
        self::assertTrue($lignes[0]->avecHeure);
        self::assertEquals(new \DateTimeImmutable('2026-12-31 18:00'), $lignes[0]->date);
    }

    public function testUnEntretienEstAVenirOuNonSelonLHorloge(): void
    {
        $this->ajouter(StatutCandidature::EntretienTechnique, envoi: '2026-12-01', entretien: '2026-12-20 14:00', entreprise: 'Futur');
        $this->ajouter(StatutCandidature::EntretienTechnique, envoi: '2026-12-01', entretien: '2026-12-10 14:00', entreprise: 'Passé');

        $parEntreprise = [];
        foreach ($this->lignesDe($this->rassembler(), RubriqueExport::Entretiens) as $ligne) {
            $parEntreprise[$ligne->entreprise] = $ligne->aVenir;
        }

        self::assertTrue($parEntreprise['Futur']);
        self::assertFalse($parEntreprise['Passé']);
    }

    public function testUnEvenementPasseMaisSuiviEstInclusEtUnNonSuiviEstExclu(): void
    {
        $this->ajouterEvenement('suivi', '2026-12-05 10:00', true);
        $this->ajouterEvenement('ignore', '2026-12-06 10:00', false);

        $lignes = $this->lignesDe($this->rassembler(), RubriqueExport::Evenements);

        self::assertCount(1, $lignes);
        self::assertSame('Salon suivi', $lignes[0]->intitule);
        self::assertSame('Lille', $lignes[0]->lieu);
        self::assertFalse($lignes[0]->aVenir);
    }

    public function testLesLignesSontTrieesParDate(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-20', entreprise: 'C');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-05', entreprise: 'A');
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-10', entreprise: 'B');

        $entreprises = array_map(static fn (LigneDemarche $l): string => $l->entreprise, $this->rassembler([RubriqueExport::Candidatures])->lignes());

        self::assertSame(['A', 'B', 'C'], $entreprises);
    }

    public function testUneCandidatureApparaitDansChaqueRubriqueQuiLaConcerne(): void
    {
        $this->ajouter(StatutCandidature::EntretienRh, envoi: '2026-12-05', relance: '2026-12-10', entretien: '2026-12-12 09:30');

        $recapitulatif = $this->rassembler();

        self::assertSame(1, $recapitulatif->nombre(RubriqueExport::Candidatures));
        self::assertSame(1, $recapitulatif->nombre(RubriqueExport::Relances));
        self::assertSame(1, $recapitulatif->nombre(RubriqueExport::Entretiens));
        self::assertSame(3, $recapitulatif->total());
    }

    public function testUneRubriqueNonDemandeeEstAbsente(): void
    {
        $this->ajouter(StatutCandidature::EntretienRh, envoi: '2026-12-05', relance: '2026-12-10', entretien: '2026-12-12 09:30');
        $this->ajouterEvenement('suivi', '2026-12-05 10:00', true);

        $recapitulatif = $this->rassembler([RubriqueExport::Entretiens]);

        self::assertSame(1, $recapitulatif->total());
        self::assertSame(0, $recapitulatif->nombre(RubriqueExport::Candidatures));
        self::assertSame(0, $recapitulatif->nombre(RubriqueExport::Relances));
        self::assertSame(0, $recapitulatif->nombre(RubriqueExport::Evenements));
    }

    public function testSansAucuneRubriqueLeRecapitulatifEstVide(): void
    {
        $this->ajouter(StatutCandidature::Envoyee, envoi: '2026-12-05');

        self::assertSame(0, $this->rassembler([])->total());
    }

    public function testLeSuiviEstVideTantQuAucuneCandidatureNExiste(): void
    {
        self::assertTrue($this->rassembleur()->suiviVide());

        $this->ajouter(StatutCandidature::AEnvoyer);

        self::assertFalse($this->rassembleur()->suiviVide());
    }
}
