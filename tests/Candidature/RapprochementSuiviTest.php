<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\RapprochementSuivi;
use App\Candidature\StatutCandidature;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\SuiviFactice;

/** Pour chaque offre : la candidature qui lui est liée, et sinon la meilleure candidature de même entreprise et d'intitulé proche. */
final class RapprochementSuiviTest extends BaseDeDonneesTestCase
{
    private function rapprochement(): RapprochementSuivi
    {
        return self::getContainer()->get(RapprochementSuivi::class);
    }

    private function offre(string $intitule = 'Développeur PHP', ?string $entreprise = 'Acme', string $id = '1'): Offre
    {
        $brute = new OffreBrute('adzuna', $id, $intitule, $entreprise, remote: true);

        return $this->enregistreur()->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0];
    }

    private function suivie(StatutCandidature $statut, string $entreprise = 'Acme', string $intitule = 'Développeur PHP', ?Offre $offre = null, string $majLe = '2026-12-28 10:00:00'): int
    {
        return (int) SuiviFactice::candidature($this->em, $entreprise, $intitule, $statut, $offre, null, $majLe)->getId();
    }

    /** @return array<int, int> id d'offre => id de candidature */
    private function ids(array $candidatures): array
    {
        return array_map(static fn ($c): int => (int) $c->getId(), $candidatures);
    }

    public function testLaCandidatureLieeALOffreEstSaCandidature(): void
    {
        $offre = $this->offre();
        $id = $this->suivie(StatutCandidature::Envoyee, offre: $offre);

        $rapprochement = $this->rapprochement()->pour([$offre]);

        self::assertSame([$offre->getId() => $id], $this->ids($rapprochement['candidatures']));
        self::assertSame([], $rapprochement['semblables']);
    }

    public function testUneCandidatureDeMemeEntrepriseEtDIntituleProcheEstSemblable(): void
    {
        $offre = $this->offre('PHP Developer H/F');
        $id = $this->suivie(StatutCandidature::Envoyee, intitule: 'Développeur PHP');

        $rapprochement = $this->rapprochement()->pour([$offre]);

        self::assertSame([], $rapprochement['candidatures']);
        self::assertSame([$offre->getId() => $id], $this->ids($rapprochement['semblables']));
    }

    public function testLEntrepriseSeCompareSansFormeJuridiqueNiCasse(): void
    {
        $offre = $this->offre(entreprise: 'ACME');
        $id = $this->suivie(StatutCandidature::Envoyee, entreprise: 'Acme SAS');

        self::assertSame([$offre->getId() => $id], $this->ids($this->rapprochement()->pour([$offre])['semblables']));
    }

    public function testUneAutreEntrepriseNEstPasSemblable(): void
    {
        $offre = $this->offre(entreprise: 'Umbrella');
        $this->suivie(StatutCandidature::Envoyee, entreprise: 'Acme');

        self::assertSame([], $this->rapprochement()->pour([$offre])['semblables']);
    }

    public function testUnIntituleDifferentNEstPasSemblable(): void
    {
        $offre = $this->offre('Développeur Java');
        $this->suivie(StatutCandidature::Envoyee, intitule: 'Développeur PHP');

        self::assertSame([], $this->rapprochement()->pour([$offre])['semblables']);
    }

    public function testUneEntrepriseInconnueDesDeuxCotesNEstJamaisSemblable(): void
    {
        $offre = $this->offre(entreprise: null);
        $this->suivie(StatutCandidature::Envoyee, entreprise: '');

        self::assertSame([], $this->rapprochement()->pour([$offre])['semblables']);
    }

    public function testUneCandidatureEnvoyeeEstPrefereeAUneAEnvoyerMemePlusRecente(): void
    {
        $offre = $this->offre();
        $envoyee = $this->suivie(StatutCandidature::Envoyee, majLe: '2026-12-20 10:00:00');
        $this->suivie(StatutCandidature::AEnvoyer, majLe: '2026-12-28 10:00:00');

        self::assertSame([$offre->getId() => $envoyee], $this->ids($this->rapprochement()->pour([$offre])['semblables']));
    }

    public function testAStatutEgalLaPlusRecemmentModifieeGagne(): void
    {
        $offre = $this->offre();
        $this->suivie(StatutCandidature::Envoyee, majLe: '2026-12-20 10:00:00');
        $recente = $this->suivie(StatutCandidature::Refusee, majLe: '2026-12-28 10:00:00');

        self::assertSame([$offre->getId() => $recente], $this->ids($this->rapprochement()->pour([$offre])['semblables']));
    }

    public function testUneCandidatureProprePourEnvoyeeNeLaisseAucunSemblable(): void
    {
        $offre = $this->offre();
        $propre = $this->suivie(StatutCandidature::Envoyee, offre: $offre);
        $this->suivie(StatutCandidature::Envoyee, intitule: 'PHP Developer');

        $rapprochement = $this->rapprochement()->pour([$offre]);

        self::assertSame([$offre->getId() => $propre], $this->ids($rapprochement['candidatures']));
        self::assertSame([], $rapprochement['semblables']);
    }

    public function testUneCandidatureProprePourAEnvoyerGardeLeSemblable(): void
    {
        $offre = $this->offre();
        $propre = $this->suivie(StatutCandidature::AEnvoyer, offre: $offre);
        $envoyee = $this->suivie(StatutCandidature::Envoyee, intitule: 'PHP Developer');

        $rapprochement = $this->rapprochement()->pour([$offre]);

        self::assertSame([$offre->getId() => $propre], $this->ids($rapprochement['candidatures']));
        self::assertSame([$offre->getId() => $envoyee], $this->ids($rapprochement['semblables']));
    }

    public function testUneCandidatureLieeAUneAutreOffreCompteCommeSemblable(): void
    {
        $envoyee = $this->offre('Développeur PHP', 'Acme', '1');
        $autre = $this->offre('PHP Developer', 'Acme', '2');
        $id = $this->suivie(StatutCandidature::Envoyee, offre: $envoyee);

        $rapprochement = $this->rapprochement()->pour([$autre]);

        self::assertSame([$autre->getId() => $id], $this->ids($rapprochement['semblables']));
    }

    public function testUneOffreSansRapportNApparaitNulPart(): void
    {
        $liee = $this->offre('Développeur PHP', 'Acme', '1');
        $seule = $this->offre('Architecte réseau', 'Hooli', '2');
        $this->suivie(StatutCandidature::Envoyee, offre: $liee);

        $rapprochement = $this->rapprochement()->pour([$liee, $seule]);

        self::assertSame([$liee->getId()], array_keys($rapprochement['candidatures']));
        self::assertArrayNotHasKey($seule->getId(), $rapprochement['semblables']);
    }

    public function testUneListeVideDonneDeuxTableauxVides(): void
    {
        $this->suivie(StatutCandidature::Envoyee);

        self::assertSame(['candidatures' => [], 'semblables' => []], $this->rapprochement()->pour([]));
    }

    public function testConnueVautPourUneOffreAuSuiviOuSemblable(): void
    {
        $liee = $this->offre('Développeur PHP', 'Acme', '1');
        $semblable = $this->offre('PHP Developer', 'Acme', '2');
        $autre = $this->offre('Architecte réseau', 'Hooli', '3');
        $this->suivie(StatutCandidature::Envoyee, offre: $liee);

        self::assertTrue($this->rapprochement()->connue($liee));
        self::assertTrue($this->rapprochement()->connue($semblable));
        self::assertFalse($this->rapprochement()->connue($autre));
    }
}
