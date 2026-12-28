<?php

declare(strict_types=1);

namespace App\Tests\Assistant;

use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Ia\RegistreFournisseurs;
use App\Offre\RegistreSources;
use App\Recherche\RechercheRepository;
use App\Tests\Support\CvFictif;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;
use App\Tests\Support\SourceFactice;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Parcours de l'assistant de première connexion, de l'instance vierge à la première recherche lancée.
 * Aucun réseau : faux fournisseur d'IA, fausse source d'offres, données fictives (« Camille Exemple »).
 */
final class ParcoursAssistantTest extends WebTestCase
{
    private const JETON_VISIBLE = 'jeton-claude-fictif-a-ne-jamais-afficher';
    private const ID_ADZUNA = 'identifiant-adzuna-fictif';
    private const CLE_ADZUNA = 'cle-adzuna-fictive-a-ne-jamais-afficher';

    private string $dossier;
    private KernelBrowser $client;
    private SourceFactice $source;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-parcours-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    /** @param list<array<mixed>> $reponsesIa */
    private function demarrer(array $reponsesIa = [], string $agent = 'claude'): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $conteneur = static::getContainer();
        $em = $conteneur->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

        $this->source = new SourceFactice('adzuna');
        $conteneur->set(RegistreFournisseurs::class, Montage::registre(new FournisseurFactice($reponsesIa, $agent)));
        $conteneur->set(RegistreSources::class, new RegistreSources([$this->source]));
    }

    private function jeton(string $adresse): string
    {
        return (string) $this->client->request('GET', $adresse)->filter('input[name="_token"]')->first()->attr('value');
    }

    private function suivi(): SuiviAssistant
    {
        return static::getContainer()->get(SuiviAssistant::class);
    }

    private function contenu(string $adresse): string
    {
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    /** @return iterable<string, array{string}> */
    public static function ecransPrincipaux(): iterable
    {
        yield 'offres' => ['/offres'];
        yield 'suivi' => ['/suivi'];
        yield 'tableau de bord' => ['/tableau-de-bord'];
        yield 'bibliothèque de CV' => ['/bibliotheque'];
    }

    #[DataProvider('ecransPrincipaux')]
    public function testUnEcranPrincipalRenvoieVersLAssistantTantQueLaConfigurationEstIncomplete(string $adresse): void
    {
        $this->demarrer();

        $this->client->request('GET', $adresse);

        self::assertResponseRedirects('/assistant');
        $this->client->request('GET', '/assistant');
        self::assertResponseRedirects('/assistant/etape/1');
    }

    public function testLesRoutesTechniquesEtLesReglagesNeSontJamaisRedirigesVersLAssistant(): void
    {
        $this->demarrer();

        $this->client->request('GET', '/bibliotheque/metier/999/cv.pdf');
        self::assertResponseStatusCodeSame(404);

        $page = $this->contenu('/reglages');
        self::assertStringContainsString('Agent IA', $page, 'la section Configuration liste les étapes');
        self::assertStringContainsString('Application et notifications', $page);
        self::assertStringContainsString('(facultatif)', $page);
        $this->contenu('/profil');
        $this->contenu('/assistant/etape/1');
    }

    public function testPlusTardLaisseAccederALApplicationPendantLaSession(): void
    {
        $this->demarrer();
        $jeton = $this->jeton('/assistant/etape/1');

        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);

        self::assertResponseRedirects('/offres');
        foreach (['/offres', '/recherches', '/suivi', '/tableau-de-bord', '/bibliotheque', '/evenements'] as $ecran) {
            $this->contenu($ecran);
        }
        self::assertSame(EtapeAssistant::Fournisseur, $this->suivi()->courante(), 'rien n\'est marqué fait : l\'assistant reste à reprendre');
    }

    public function testPlusTardSansJetonValideNeChangeRien(): void
    {
        $this->demarrer();

        $this->client->request('POST', '/assistant/plus-tard', ['_token' => 'faux']);
        $this->client->request('GET', '/offres');

        self::assertResponseRedirects('/assistant');
    }

    public function testParcoursCompletDUneInstanceViergeJusquAUnePremiereRechercheLancee(): void
    {
        $this->demarrer([
            ['identite' => ['nom' => 'Camille Exemple', 'titre' => 'Développeuse PHP', 'ville' => 'Exempleville'], 'experiences' => [['poste' => 'Développeuse back-end', 'entreprise' => 'Acme', 'debut' => '2019-03']], 'competences' => ['PHP']],
            ['questions' => [['texte' => 'Quand avez-vous quitté Acme ?', 'champ' => 'dates', 'experience' => 0]]],
            ['corrections' => []],
        ]);

        $this->etape1();
        $this->etape2();
        $this->etape3();
        $this->etape4();

        $this->client->request('GET', '/assistant');
        self::assertResponseRedirects('/assistant/pret');
        $pret = $this->contenu('/assistant/pret');
        self::assertStringContainsString('C\'est prêt', $pret);
        self::assertSame(1, substr_count($pret, '(facultatif)'), 'l\'étape 5 ne bloque pas');
        self::assertStringContainsString('Développeuse web', $this->contenu('/offres'));
    }

    private function etape1(): void
    {
        $this->client->request('GET', '/offres');
        self::assertResponseRedirects('/assistant');

        $jeton = $this->jeton('/assistant/etape/1');
        $this->client->request('POST', '/assistant/fournisseur/claude/tester', ['_token' => $jeton, 'secret' => self::JETON_VISIBLE]);
        self::assertResponseRedirects('/assistant/etape/1');

        self::assertSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Fournisseur));
        self::assertNotNull(static::getContainer()->get(CoffreSecrets::class)->lire(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN));
        foreach (['/assistant/etape/1', '/reglages'] as $adresse) {
            self::assertStringNotContainsString(self::JETON_VISIBLE, $this->contenu($adresse), 'un secret n\'est jamais réaffiché');
        }
    }

    private function etape2(): void
    {
        $jeton = $this->jeton('/assistant/etape/2');
        $chemin = $this->dossier.'/cv-camille-exemple.pdf';
        file_put_contents($chemin, CvFictif::contenu());
        $this->client->request('POST', '/assistant/profil/cv', ['_token' => $jeton], ['cv' => new UploadedFile($chemin, 'cv-camille-exemple.pdf', 'application/pdf', null, true)]);
        self::assertResponseRedirects('/assistant/etape/2');

        $page = $this->client->request('GET', '/assistant/etape/2');
        self::assertStringContainsString('Question 1 sur 1', (string) $this->client->getResponse()->getContent());
        $this->client->request('POST', (string) $page->filter('form[action*="/repondre"]')->attr('action'), ['_token' => $jeton, 'reponse' => 'Juin 2023.']);
        self::assertResponseRedirects('/assistant/etape/2');

        $relecture = $this->contenu('/assistant/etape/2');
        self::assertStringContainsString('Camille Exemple', $relecture);
        self::assertStringContainsString('Ce profil me convient', $relecture);
        $this->client->request('POST', '/assistant/profil/valider', ['_token' => $jeton]);
        self::assertResponseRedirects('/assistant/etape/3');
        self::assertSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Profil));
    }

    private function etape3(): void
    {
        $jeton = $this->jeton('/assistant/etape/3');
        $this->client->request('POST', '/assistant/sources/adzuna', ['_token' => $jeton, 'champs' => [
            CoffreSecrets::ADZUNA_APP_ID => self::ID_ADZUNA,
            CoffreSecrets::ADZUNA_APP_KEY => self::CLE_ADZUNA,
        ]]);
        self::assertResponseRedirects('/assistant/etape/3');

        self::assertSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Sources));
        $page = $this->contenu('/assistant/etape/3');
        self::assertStringNotContainsString(self::CLE_ADZUNA, $page);
        self::assertStringNotContainsString(self::ID_ADZUNA, $page);
        self::assertStringContainsString('Déjà active', $page, 'Remotive est mentionnée comme déjà active');
    }

    private function etape4(): void
    {
        $jeton = $this->jeton('/assistant/etape/4');
        $this->source->intitulesCherches = []; // oublie l'appel « Tester » de l'étape 3
        $this->client->request('POST', '/assistant/recherche', ['_token' => $jeton, 'intitules' => "Développeuse web\nWeb developer", 'mode' => 'remote']);
        self::assertResponseRedirects('/assistant/etape/4');

        $recherches = static::getContainer()->get(RechercheRepository::class)->toutes();
        self::assertCount(1, $recherches);
        self::assertSame(['Développeuse web', 'Web developer'], $recherches[0]->getIntitules());
        self::assertTrue($recherches[0]->isRemote());
        self::assertSame(['Développeuse web', 'Web developer'], $this->source->intitulesCherches, 'la recherche est lancée tout de suite');
        self::assertGreaterThan(0, $recherches[0]->getDernieresNouvelles());
        self::assertSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Recherche));
        self::assertStringContainsString('Voir les offres', $this->contenu('/assistant/etape/4'));
    }

    public function testUneRechercheSansIntituleOuSansVilleEstRefuseeSansRienCreer(): void
    {
        $this->demarrer();
        $jeton = $this->jeton('/assistant/etape/4');

        $this->client->request('POST', '/assistant/recherche', ['_token' => $jeton, 'intitules' => "  \n ", 'mode' => 'remote']);
        $this->client->request('POST', '/assistant/recherche', ['_token' => $jeton, 'intitules' => 'Développeuse web', 'mode' => 'ville', 'ville' => '']);

        self::assertCount(0, static::getContainer()->get(RechercheRepository::class)->toutes());
        self::assertNotSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Recherche));
    }

    public function testUneEtapePasseeSeReprendDepuisLaConfiguration(): void
    {
        $this->demarrer();
        $jeton = $this->jeton('/assistant/etape/1');

        $this->client->request('POST', '/assistant/etape/1/passer', ['_token' => $jeton]);
        self::assertResponseRedirects('/assistant/etape/2');
        self::assertSame(StatutEtape::Passee, $this->suivi()->statut(EtapeAssistant::Fournisseur));
        self::assertSame(EtapeAssistant::Profil, $this->suivi()->courante());

        $reglages = $this->contenu('/reglages');
        self::assertStringContainsString('/assistant/etape/1', $reglages, '« Reprendre » mène à l\'étape passée');
        self::assertStringContainsString('Passée', $reglages);
    }

    public function testPasserLEtapeNotificationsMeneALEcranCEstPret(): void
    {
        $this->demarrer();
        foreach (EtapeAssistant::requises() as $etape) {
            $this->suivi()->marquer($etape, StatutEtape::Faite);
        }
        $page = $this->client->request('GET', '/assistant/etape/5');
        self::assertSame('Étape 5 sur 5', $page->filter('#resume-etape')->text());
        $jeton = (string) $page->filter('input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/assistant/etape/5/passer', ['_token' => $jeton]);

        self::assertResponseRedirects('/assistant/pret');
        self::assertSame(StatutEtape::Passee, $this->suivi()->statut(EtapeAssistant::Installation));
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testLaCarteCodexAfficheUnLibelleAuDessusDeChaqueCommande(): void
    {
        $this->demarrer(agent: 'codex');
        $libelles = [
            'Avec Docker : se connecter',
            'Avec Docker : vérifier la connexion',
            'Sans Docker : se connecter',
            'Sans Docker : vérifier la connexion',
        ];

        $carte = $this->client->request('GET', '/assistant/etape/1')->filter('section[aria-labelledby="agent-codex"]');

        self::assertSame($libelles, $carte->filter('.consigne div > p')->each(static fn ($p): string => $p->text()));
        self::assertSame($libelles, $carte->filter('.consigne .copie input')->extract(['aria-label']));
    }

    public function testUneAdresseLinkedinEstRefuseeAvecLExplicationEtLeLienVersLExportPdf(): void
    {
        $this->demarrer();
        $jeton = $this->jeton('/assistant/etape/2');

        $this->client->request('POST', '/assistant/profil/lien', ['_token' => $jeton, 'url' => 'https://www.linkedin.com/in/camille-exemple']);

        self::assertResponseRedirects('/assistant/etape/2?linkedin=1');
        $page = $this->contenu('/assistant/etape/2?linkedin=1');
        self::assertStringContainsString('LinkedIn n\'autorise pas', $page);
        self::assertStringContainsString('Utiliser l\'export PDF', $page);
    }
}
