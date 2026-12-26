<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\ExportCsvSuivi;
use App\Candidature\StatutCandidature;
use PHPUnit\Framework\TestCase;

final class ExportCsvSuiviTest extends TestCase
{
    private static function candidature(string $entreprise, ?string $notes = null): Candidature
    {
        $candidature = new Candidature($entreprise, 'Architecte IA', StatutCandidature::Envoyee, new \DateTimeImmutable('2026-12-01'));
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->dateEnvoi = new \DateTimeImmutable('2026-12-20');
        $donnees->remunerationMensuelle = 5000;
        $donnees->notes = $notes;
        $candidature->decrire($donnees);

        return $candidature;
    }

    public function testLeFichierCommenceParLeBomEtUtiliseLePointVirguleEtCrlf(): void
    {
        $csv = ExportCsvSuivi::contenu([self::candidature('Acme')]);

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lignes = explode("\r\n", rtrim(substr($csv, 3), "\r\n"));
        self::assertCount(2, $lignes);
        self::assertStringStartsWith('Entreprise;Intitulé;Lien;Source;', $lignes[0]);
        self::assertSame(13, count(explode(';', $lignes[0])));
        self::assertStringStartsWith('Acme;Architecte IA;;;20/12/2026;Envoyée;', $lignes[1]);
        self::assertStringContainsString(';5000;', $lignes[1]);
    }

    public function testLesChampsAvecSeparateurGuillemetOuRetourALaLigneSontEntoures(): void
    {
        $csv = ExportCsvSuivi::contenu([self::candidature('Acme; Exemple', "Dit \"oui\"; rappeler\nlundi")]);

        self::assertStringContainsString("\"Acme; Exemple\";Architecte IA", $csv);
        self::assertStringContainsString("\"Dit \"\"oui\"\"; rappeler\nlundi\"", $csv);
    }

    public function testUnTexteQuiRessembleAUneFormuleEstNeutralise(): void
    {
        $csv = ExportCsvSuivi::contenu([self::candidature('=SOMME(A1:A2)')]);

        self::assertStringContainsString("\r\n'=SOMME(A1:A2);", $csv);
    }

    public function testSansCandidatureLeFichierNeContientQueLesEntetes(): void
    {
        $csv = ExportCsvSuivi::contenu([]);

        self::assertSame(1, substr_count($csv, "\r\n"));
    }
}
