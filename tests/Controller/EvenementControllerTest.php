<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Configuration\CoffreSecrets;
use App\Evenement\EvenementBrut;
use App\Evenement\FranceTravailEvenements;
use App\Evenement\TypeEvenement;
use App\FranceTravail\GeocodeurCommune;
use App\Reglages\StockReglages;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Écran /evenements : ce qu'il manque pour voir les événements, une étape à la fois. Aucun réseau, identifiants fictifs. */
final class EvenementControllerTest extends WebTestCase
{
    private const ANCRE = 'source-france_travail';

    private string $dossier;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-evenements-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->demarrer();
        $this->remettreLeGuidageAPlusTard();
    }

    private function demarrer(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    /** Sans configuration, les écrans renvoient vers le guidage, sauf après « Plus tard » (retenu en session). */
    private function remettreLeGuidageAPlusTard(): void
    {
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    private function connecterFranceTravail(): void
    {
        $coffre = static::getContainer()->get(CoffreSecrets::class);
        $coffre->enregistrer(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID, 'id-fictif');
        $coffre->enregistrer(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET, 'secret-fictif');
    }

    public function testSansFranceTravailLEcranMeneAuBonFormulaire(): void
    {
        $page = $this->client->request('GET', '/evenements');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('FRANCE_TRAVAIL_CLIENT', $page->html());
        self::assertCount(0, $page->filter('form[action="/evenements/actualiser"]'));
        self::assertCount(0, $page->filter('.puces'), 'rien à filtrer');
        $lien = $page->selectLink('Connecter France Travail')->attr('href');
        self::assertSame('/assistant/etape/3#'.self::ANCRE, $lien);

        $etape = $this->client->request('GET', '/assistant/etape/3');
        $carte = $etape->filter('section[aria-labelledby="'.self::ANCRE.'"]');
        self::assertCount(1, $etape->filter('#'.self::ANCRE));
        self::assertCount(1, $carte->filter('form[action="/assistant/sources/france_travail"]'));
        self::assertCount(3, $carte->filter('ol li'));
        self::assertStringNotContainsString('ignorez', $carte->text());
    }

    public function testUnFiltreSansResultatRameneATousLesEvenements(): void
    {
        $page = $this->client->request('GET', '/evenements?onglet=suivis');

        self::assertSame('/evenements', $page->selectLink('Voir tous les événements')->attr('href'));
    }

    public function testConnecteSansVilleLEcranDemandeLaZone(): void
    {
        $this->connecterFranceTravail();
        $page = $this->client->request('GET', '/evenements');

        self::assertCount(1, $page->filter('form[action="/evenements/ville"] input[name="ville"]'));
        self::assertCount(0, $page->selectLink('Connecter France Travail'));
        self::assertCount(0, $page->filter('form[action="/evenements/actualiser"]'));

        $carte = $this->client->request('GET', '/assistant/etape/3')->filter('section[aria-labelledby="'.self::ANCRE.'"]');
        self::assertSame('/evenements', $carte->selectLink('Voir les événements')->attr('href'));
        self::assertCount(0, $carte->filter('ol'), 'la démarche ne sert plus une fois connecté');
    }

    public function testConnecteAvecUneVilleOnPeutActualiser(): void
    {
        $this->connecterFranceTravail();
        $reglages = static::getContainer()->get(StockReglages::class);
        $reglages->charger()->setVilleParDefaut('Exempleville');
        $reglages->enregistrer();
        $page = $this->client->request('GET', '/evenements');

        self::assertCount(1, $page->filter('form[action="/evenements/actualiser"]'));
        self::assertSelectorTextContains('main', 'Aucun événement à venir.');
        self::assertStringContainsString('Autour de Exempleville (30 km)', $page->filter('details summary')->text());
    }

    public function testChoisirSaVilleAfficheSesEvenements(): void
    {
        $this->simulerFranceTravail();

        $this->envoyerVille('exempleville');

        self::assertResponseRedirects('/evenements');
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Salon fictif');
        self::assertStringContainsString('Autour de Exempleville (30 km)', $page->filter('details summary')->text());
    }

    public function testUneVilleIntrouvableSeCorrigeSurPlace(): void
    {
        $this->simulerFranceTravail();

        $page = $this->envoyerVille('Nullepart');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Nullepart', $page->filter('#ville-evenements')->attr('value'));
        self::assertStringContainsString('introuvable', $page->filter('.ville-evenements [role="alert"]')->text());
        self::assertNull(static::getContainer()->get(StockReglages::class)->charger()->getVilleParDefaut());
    }

    private function envoyerVille(string $ville): Crawler
    {
        $formulaire = $this->client->request('GET', '/evenements')->filter('.ville-evenements')->form(['ville' => $ville]);

        return $this->client->submit($formulaire);
    }

    /** Une seule commune connue, « Exempleville », et un seul événement ; le cache reste en mémoire. */
    private function simulerFranceTravail(): void
    {
        // Un service déjà utilisé ne se remplace pas : on repart d'un noyau et d'une base neufs.
        static::ensureKernelShutdown();
        (new Filesystem())->remove(glob($this->dossier.'/*') ?: []);
        $this->demarrer();
        $geo = new MockHttpClient(static fn (string $methode, string $url): MockResponse => new MockResponse(
            str_contains($url, 'nom=exempleville') ? '[{"nom":"Exempleville"}]' : '[]',
        ), 'https://geo.exemple.test');
        static::getContainer()->set(GeocodeurCommune::class, new GeocodeurCommune($geo, new ArrayAdapter()));
        $source = $this->createStub(FranceTravailEvenements::class);
        $source->method('estConfiguree')->willReturn(true);
        $source->method('chercher')->willReturn([
            new EvenementBrut('france_travail', 'V1', 'Salon fictif', TypeEvenement::Salon, new \DateTimeImmutable('+10 days'), 'Exempleville'),
        ]);
        static::getContainer()->set(FranceTravailEvenements::class, $source);
        $this->remettreLeGuidageAPlusTard();
    }
}
