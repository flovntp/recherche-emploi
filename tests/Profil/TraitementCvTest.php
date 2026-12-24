<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Ia\ErreurFournisseur;
use App\Profil\DepotCv;
use App\Profil\ErreurProfil;
use App\Profil\ExtractionProfil;
use App\Profil\GenerateurQuestions;
use App\Profil\ImportCvEnLigne;
use App\Profil\LecteurPdf;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use App\Profil\StockProfil;
use App\Profil\TraitementCv;
use App\Tests\Support\CvFictif;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class TraitementCvTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-test-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testLeLecteurPdfExtraitLeTexteDuCvFictif(): void
    {
        $texte = (new LecteurPdf())->texte(CvFictif::contenu());

        self::assertStringContainsString('Camille Exemple', $texte);
        self::assertStringContainsString('Acme', $texte);
        self::assertStringContainsString('Symfony', $texte);
    }

    public function testLeLecteurPdfRefuseUnPdfCorrompu(): void
    {
        $this->expectException(ErreurProfil::class);

        (new LecteurPdf())->texte('%PDF-1.4 contenu cassé');
    }

    public function testLeDepotRefuseUnFichierQuiNEstPasUnPdf(): void
    {
        $this->expectException(ErreurProfil::class);
        $this->expectExceptionMessage('pas un PDF');

        (new DepotCv($this->dossier))->enregistrer('<html>pas un pdf</html>');
    }

    public function testLeDepotEcritSousLeDossierDeDonnees(): void
    {
        $depot = new DepotCv($this->dossier);
        $relatif = $depot->enregistrer(CvFictif::contenu());

        self::assertSame('cv/cv.pdf', $relatif);
        self::assertFileExists($this->dossier.'/cv/cv.pdf');
    }

    public function testParcoursCompletDepuisUnPdf(): void
    {
        $ia = new FournisseurFactice([
            ['identite' => ['nom' => 'Camille Exemple'], 'experiences' => [['poste' => 'Développeuse back-end', 'entreprise' => 'Acme', 'debut' => '2019-03']], 'competences' => ['PHP']],
            ['questions' => [['texte' => 'Quand avez-vous quitté Acme ?', 'champ' => 'dates', 'experience' => 0]]],
        ]);
        $stock = Montage::stockProfil();
        $traitement = $this->traitement($ia, $stock);

        $fichier = $this->fichierPdf();
        $questions = $traitement->importerPdf($fichier);

        $profil = $stock->charger();
        self::assertSame(1, $questions);
        self::assertSame('Camille Exemple', $profil->getNomComplet());
        self::assertSame('cv/cv.pdf', $profil->getCvFichier());
        self::assertStringContainsString('Acme', (string) $profil->getCvTexte());
        self::assertStringContainsString('Camille Exemple', $ia->prompts[0], 'le texte du CV est envoyé à l\'IA');
        self::assertSame('Quand avez-vous quitté Acme ?', $profil->questionEnAttente()?->getTexte());
        self::assertSame(2, $stock->enregistrements);
        self::assertFileExists($this->dossier.'/cv/cv.pdf');
    }

    public function testUneErreurDeLIaNeDetruitPasLeProfil(): void
    {
        $ia = new FournisseurFactice([ErreurFournisseur::binaireIntrouvable('claude')]);
        $stock = Montage::stockProfil();
        $stock->charger()->setNomComplet('Camille Exemple');

        try {
            $this->traitement($ia, $stock)->importerPdf($this->fichierPdf());
            self::fail('L\'erreur du fournisseur doit remonter.');
        } catch (ErreurFournisseur $e) {
            self::assertStringContainsString('claude', $e->getMessage());
            self::assertSame('Camille Exemple', $stock->charger()->getNomComplet());
        }
    }

    public function testImportDepuisUneUrl(): void
    {
        $html = '<html><head><style>p{}</style><script>alert(1)</script></head><body><h1>Camille Exemple</h1><p>Développeuse PHP chez Acme depuis 2019, spécialisée Symfony &amp; Doctrine.</p></body></html>';
        $client = new MockHttpClient(new MockResponse($html, ['response_headers' => ['content-type' => 'text/html; charset=utf-8']]));
        $texte = (new ImportCvEnLigne($client, new LecteurPdf()))->texte('https://cv.example.org/camille');

        self::assertStringContainsString('Camille Exemple', $texte);
        self::assertStringContainsString('Symfony & Doctrine', $texte);
        self::assertStringNotContainsString('alert', $texte);
    }

    public function testImportRefuseLesAdressesInternesEtLesSchemasInconnus(): void
    {
        $import = new ImportCvEnLigne(new MockHttpClient(), new LecteurPdf());

        foreach (['file:///etc/passwd', 'http://localhost/cv', 'http://192.168.1.10/cv', 'http://127.0.0.1:8080/', 'pas une url'] as $adresse) {
            try {
                $import->texte($adresse);
                self::fail("« $adresse » aurait dû être refusée.");
            } catch (ErreurProfil) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function fichierPdf(): UploadedFile
    {
        $chemin = $this->dossier.'/depose.pdf';
        file_put_contents($chemin, CvFictif::contenu());

        return new UploadedFile($chemin, 'cv-camille-exemple.pdf', 'application/pdf', null, true);
    }

    private function traitement(FournisseurFactice $ia, StockProfil $stock): TraitementCv
    {
        $registre = Montage::registre($ia);
        $lecteur = new LecteurPdf();

        return new TraitementCv(
            new DepotCv($this->dossier),
            $lecteur,
            new ImportCvEnLigne(new MockHttpClient(), $lecteur),
            new ExtractionProfil($registre, new ProfilHydrateur()),
            new GenerateurQuestions($registre, new ProfilExporteur()),
            $stock,
        );
    }
}
