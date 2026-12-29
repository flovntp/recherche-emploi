<?php

declare(strict_types=1);

namespace App\Tests\Export;

use App\Export\ExportCsvDemarches;
use App\Export\LigneDemarche;
use App\Export\Periode;
use App\Export\Recapitulatif;
use App\Export\RubriqueExport;
use PHPUnit\Framework\TestCase;

final class ExportCsvDemarchesTest extends TestCase
{
    private static function ligne(string $entreprise = 'Acme', string $date = '2026-12-20', bool $avecHeure = false, RubriqueExport $rubrique = RubriqueExport::Candidatures): LigneDemarche
    {
        return new LigneDemarche(
            rubrique: $rubrique,
            date: new \DateTimeImmutable($date),
            avecHeure: $avecHeure,
            entreprise: $entreprise,
            intitule: 'Architecte IA',
            statut: 'Envoyée',
            lieu: 'Lille',
            contact: 'Camille Fictive',
            source: 'jobicy',
            lien: 'https://exemple.test/offre',
            aVenir: false,
        );
    }

    /** @param list<LigneDemarche> $lignes */
    private static function csv(array $lignes): string
    {
        $periode = Periode::depuis('perso', '2026-12-01', '2026-12-31', new \DateTimeImmutable('2026-12-28'));

        return ExportCsvDemarches::contenu(new Recapitulatif($periode, $lignes));
    }

    /** @return list<string> */
    private static function lignesDuFichier(string $csv): array
    {
        return explode("\r\n", rtrim(substr($csv, 3), "\r\n"));
    }

    public function testLeFichierCommenceParLeBomEtLesEntetesSontSeparesParDesPointsVirgules(): void
    {
        $csv = self::csv([self::ligne()]);

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertSame('Rubrique;Date;Entreprise;Intitulé;Statut;Lieu;Contact;Source;Lien', self::lignesDuFichier($csv)[0]);
        self::assertCount(2, self::lignesDuFichier($csv));
    }

    public function testUneDateSansHeureSEcritJourMoisAnnee(): void
    {
        $lignes = self::lignesDuFichier(self::csv([self::ligne(date: '2026-12-20 00:00')]));

        self::assertStringContainsString(';20/12/2026;Acme;Architecte IA;Envoyée;Lille;Camille Fictive;jobicy;https://exemple.test/offre', $lignes[1]);
        self::assertStringStartsWith('Candidatures envoyées;', $lignes[1]);
    }

    public function testUneDateAvecHeureAjouteLHeureEtLesMinutes(): void
    {
        $lignes = self::lignesDuFichier(self::csv([self::ligne(date: '2026-12-20 14:05', avecHeure: true, rubrique: RubriqueExport::Entretiens)]));

        self::assertStringContainsString(';20/12/2026 14:05;', $lignes[1]);
    }

    public function testUnTexteQuiRessembleAUneFormuleEstNeutralise(): void
    {
        $csv = self::csv([self::ligne(entreprise: '=SOMME(A1:A2)')]);

        self::assertStringContainsString(";'=SOMME(A1:A2);", $csv);
        self::assertStringNotContainsString(";=SOMME", $csv);
    }

    public function testSansLigneLeFichierNeContientQueLesEntetes(): void
    {
        self::assertSame(1, substr_count(self::csv([]), "\r\n"));
    }
}
