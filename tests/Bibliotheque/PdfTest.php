<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\ContenuCv;
use App\Bibliotheque\GenerateurPdf;
use App\Offre\Offre;
use App\Profil\Profil;
use App\Profil\ProfilHydrateur;
use App\Tests\Profil\ProfilTest;
use App\Tests\Support\BaseDeDonneesTestCase;
use Smalot\PdfParser\Parser;
use Symfony\Component\Filesystem\Filesystem;

/** Le PDF garde les accents (police DejaVu) et n'appelle aucune ressource distante. */
final class PdfTest extends BaseDeDonneesTestCase
{
    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = sys_get_temp_dir().'/vntp-pdf-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->cache);
        parent::tearDown();
    }

    private function generateur(): GenerateurPdf
    {
        return new GenerateurPdf(self::getContainer()->get('twig'), $this->cache);
    }

    private function profil(): Profil
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());

        return $profil;
    }

    public function testLeCvContientLeTexteAccentue(): void
    {
        $contenu = ContenuCv::depuisTableau(BibliothequeCvTest::reponseBase());

        $pdf = $this->generateur()->cv($contenu, $this->profil());

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('DejaVuSans', $pdf, 'La police DejaVu doit être embarquée pour garder les accents.');
        $texte = (new Parser())->parseContent($pdf)->getText();
        self::assertStringContainsString('Développeuse back-end', $texte);
        self::assertStringContainsString('Université Exemple', $texte);
        self::assertStringContainsString('Camille Exemple', $texte);
        self::assertStringContainsStringIgnoringCase('Compétences', $texte);
    }

    public function testLaLettreContientLeTexteAccentue(): void
    {
        $offre = new Offre('e1', 'Architecte IA', new \DateTimeImmutable('2026-12-20'));
        $offre->completerAvec(self::brute('remotive', '1', 'Architecte IA', 'Globex Exemple'));

        $pdf = $this->generateur()->lettre("Madame, Monsieur,\n\nVotre offre m'intéresse énormément.", $this->profil(), $offre, new \DateTimeImmutable('2026-12-24'));

        $texte = (new Parser())->parseContent($pdf)->getText();
        self::assertStringContainsString('intéresse énormément', $texte);
        self::assertStringContainsString('Globex Exemple', $texte);
        self::assertStringContainsString('Candidature', $texte);
    }

    public function testUneAnnonceEnAnglaisDonneDesRubriquesEnAnglais(): void
    {
        $contenu = ContenuCv::depuisTableau(BibliothequeCvTest::reponseBase());

        $texte = (new Parser())->parseContent($this->generateur()->cv($contenu, $this->profil(), 'English'))->getText();

        self::assertStringContainsStringIgnoringCase('Skills', $texte);
        self::assertStringContainsStringIgnoringCase('Experience', $texte);
        self::assertStringNotContainsStringIgnoringCase('Compétences', $texte);
    }

    public function testLeContenuEstEchappeEtAucuneImageDistanteNEstChargee(): void
    {
        $contenu = ContenuCv::depuisTableau(['titre' => 'Test', 'accroche' => '<img src="https://exemple.test/pixel.png"> <b>gras</b>']);

        $pdf = $this->generateur()->cv($contenu, $this->profil());

        $texte = (new Parser())->parseContent($pdf)->getText();
        self::assertStringContainsString('<img src=', $texte, 'Le HTML venu de l\'IA reste du texte.');
        self::assertStringNotContainsString('/Subtype /Image', $pdf);
    }
}
