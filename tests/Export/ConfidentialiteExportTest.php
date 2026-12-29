<?php

declare(strict_types=1);

namespace App\Tests\Export;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;
use App\Export\ExportCsvDemarches;
use App\Export\Periode;
use App\Export\RassembleurDemarches;
use App\Export\Recapitulatif;
use App\Export\RubriqueExport;
use App\Tests\Support\BaseDeDonneesTestCase;
use Symfony\Component\Clock\MockClock;
use Twig\Environment;

/** Notes, rémunération et échanges restent dans l'appli : ni le CSV ni le PDF ne les contiennent. */
final class ConfidentialiteExportTest extends BaseDeDonneesTestCase
{
    private const NOTE = 'NOTE-PRIVEE-QUOKKA';
    private const ECHANGE = 'ECHANGE-PRIVE-NARVAL';
    private const REMUNERATION = 7391;

    private function recapitulatif(): Recapitulatif
    {
        $maintenant = new \DateTimeImmutable('2026-12-15 10:00:00');
        $candidature = new Candidature('Acme', 'Architecte IA', StatutCandidature::EntretienRh, new \DateTimeImmutable('2026-12-01'));
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->dateEnvoi = new \DateTimeImmutable('2026-12-05');
        $donnees->dateEntretien = new \DateTimeImmutable('2026-12-12 09:30');
        $donnees->notes = self::NOTE;
        $donnees->remunerationMensuelle = self::REMUNERATION;
        $candidature->decrire($donnees);
        $candidature->definirRelance(new \DateTimeImmutable('2026-12-10'));
        $candidature->ajouterEchange(self::ECHANGE, new \DateTimeImmutable('2026-12-06'));
        $this->em->persist($candidature);
        $this->em->flush();

        $rassembleur = new RassembleurDemarches(new CandidatureRepository(self::getContainer()->get('doctrine')), $this->evenements(), new MockClock($maintenant));
        $recapitulatif = $rassembleur->rassembler(Periode::depuis('perso', '2026-12-01', '2026-12-31', $maintenant), RubriqueExport::cases());
        self::assertSame(3, $recapitulatif->total(), 'la candidature doit bien être exportée pour que le test ait un sens');

        return $recapitulatif;
    }

    private function assertRienDePrive(string $contenu): void
    {
        self::assertStringContainsString('Acme', $contenu);
        self::assertStringNotContainsString(self::NOTE, $contenu);
        self::assertStringNotContainsString(self::ECHANGE, $contenu);
        self::assertStringNotContainsString((string) self::REMUNERATION, $contenu);
    }

    public function testLeCsvNeContientNiNotesNiRemunerationNiEchanges(): void
    {
        $this->assertRienDePrive(ExportCsvDemarches::contenu($this->recapitulatif()));
    }

    public function testLeGabaritDuPdfNeContientNiNotesNiRemunerationNiEchanges(): void
    {
        $html = self::getContainer()->get(Environment::class)->render('export/pdf_recapitulatif.html.twig', [
            'recapitulatif' => $this->recapitulatif(),
            'nom' => 'Camille Fictive',
            'edite_le' => new \DateTimeImmutable('2026-12-15 10:00:00'),
        ]);

        $this->assertRienDePrive($html);
        self::assertStringContainsString('Camille Fictive', $html);
    }
}
