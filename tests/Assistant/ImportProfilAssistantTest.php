<?php

declare(strict_types=1);

namespace App\Tests\Assistant;

use App\Profil\DepotCv;
use App\Profil\ErreurLinkedin;
use App\Profil\ErreurProfil;
use App\Profil\ExtractionProfil;
use App\Profil\GenerateurQuestions;
use App\Profil\ImportCvEnLigne;
use App\Profil\LecteurPdf;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use App\Profil\StockProfil;
use App\Profil\TraitementCv;
use App\Tests\Support\ExportLinkedinFictif;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Étape 2 : l'export PDF d'un profil LinkedIn (fictif) suit la chaîne d'un CV ; une adresse LinkedIn est refusée sans réseau. */
final class ImportProfilAssistantTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-assistant-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testLExportLinkedinFictifAboutitAuProfilEtAuxQuestions(): void
    {
        $chemin = $this->dossier.'/Profile.pdf';
        file_put_contents($chemin, ExportLinkedinFictif::contenu($this->dossier.'/cache'));
        $ia = new FournisseurFactice([
            [
                'identite' => ['nom' => 'Camille Exemple', 'titre' => 'Développeuse web', 'ville' => 'Exempleville'],
                'experiences' => [
                    ['poste' => 'Développeuse back-end', 'entreprise' => 'Acme', 'debut' => '2019-03'],
                    ['poste' => 'Développeuse web junior', 'entreprise' => 'Globex Exemple', 'debut' => '2016-09', 'fin' => '2019-02'],
                ],
                'competences' => ['PHP', 'Symfony', 'Intégration d\'IA'],
            ],
            ['questions' => [
                ['texte' => 'Quel était le périmètre de votre poste chez Acme ?', 'champ' => 'perimetre', 'experience' => 0],
                ['texte' => 'Quand avez-vous quitté Globex Exemple ?', 'champ' => 'dates', 'experience' => 1],
            ]],
        ]);
        $stock = Montage::stockProfil();

        $questions = $this->traitement($ia, $stock)->importerPdf(new UploadedFile($chemin, 'Profile.pdf', 'application/pdf', null, true));

        $profil = $stock->charger();
        self::assertSame(2, $questions);
        self::assertSame('Camille Exemple', $profil->getNomComplet());
        self::assertCount(2, $profil->getExperiences());
        self::assertFalse($profil->estVide());
        self::assertStringContainsString('Principales', $ia->prompts[0],'le texte de l\'export est envoyé à l\'IA comme celui d\'un CV');
        self::assertStringContainsString('Globex Exemple', $ia->prompts[0]);
        self::assertSame(2, $profil->nombreQuestions(), 'le « M » de « Question N sur M »');
        self::assertSame(1, $profil->numeroQuestionEnCours(), 'le « N » de « Question N sur M »');
        $profil->questionEnAttente()?->marquerPassee();
        self::assertSame(2, $profil->numeroQuestionEnCours());
    }

    /** @return iterable<string, array{string}> */
    public static function adressesLinkedin(): iterable
    {
        yield 'profil' => ['https://www.linkedin.com/in/camille-exemple'];
        yield 'sans www' => ['https://linkedin.com/in/camille-exemple'];
        yield 'sous-domaine' => ['https://fr.linkedin.com/in/camille-exemple'];
        yield 'majuscules et point final' => ['HTTPS://WWW.LinkedIn.com./in/camille-exemple'];
        yield 'raccourci' => ['https://lnkd.in/exemple'];
    }

    #[DataProvider('adressesLinkedin')]
    public function testUneAdresseLinkedinEstRefuseeAvantToutAppelReseau(string $adresse): void
    {
        $appels = 0;
        $client = new MockHttpClient(static function () use (&$appels): MockResponse {
            ++$appels;

            return new MockResponse('<p>contenu</p>');
        });

        try {
            (new ImportCvEnLigne($client, new LecteurPdf()))->texte($adresse);
            self::fail('Une adresse LinkedIn doit être refusée.');
        } catch (ErreurLinkedin $e) {
            self::assertStringContainsStringIgnoringCase('export', $e->getMessage());
            self::assertStringContainsString('PDF', $e->getMessage());
        }
        self::assertSame(0, $appels, 'aucun appel HTTP');
    }

    public function testUnAutreDomaineQuiRessembleAUnDomaineLinkedinEstLu(): void
    {
        $texte = str_repeat('Camille Exemple, développeuse web à Exempleville. ', 3);
        $client = new MockHttpClient(new MockResponse('<p>'.$texte.'</p>', ['response_headers' => ['content-type' => 'text/html']]));

        $lu = (new ImportCvEnLigne($client, new LecteurPdf()))->texte('https://notlinkedin.com/camille');

        self::assertStringContainsString('Camille Exemple', $lu);
    }

    public function testLErreurLinkedinResteUneErreurDeProfil(): void
    {
        self::assertInstanceOf(ErreurProfil::class, new ErreurLinkedin());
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
