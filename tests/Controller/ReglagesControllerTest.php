<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Ia\ResultatTest;
use App\Reglages\StockReglages;
use App\Tests\Support\Montage;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/** Écran /reglages : l'IA utilisée se choisit et se teste au même endroit ; le délai de relance s'enregistre à part. */
final class ReglagesControllerTest extends WebTestCase
{
    private const CADRE_IA = 'turbo-frame#reglages-ia';

    private string $dossier;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-reglages-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    private function brancherIa(bool $disponible, ResultatTest $resultat): void
    {
        $ia = $this->createStub(FournisseurIa::class);
        $ia->method('identifiant')->willReturn('claude');
        $ia->method('nom')->willReturn('IA fictive');
        $ia->method('disponible')->willReturn($disponible);
        $ia->method('testerConnexion')->willReturn($resultat);
        static::getContainer()->set(RegistreFournisseurs::class, Montage::registre($ia));
    }

    /** @param array<string, string> $valeurs */
    private function choisirEtTester(array $valeurs): Crawler
    {
        $page = $this->client->request('GET', '/reglages');
        $this->client->submit($page->filter(self::CADRE_IA)->selectButton('Enregistrer et tester')->first()->form(), $valeurs);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $this->client->getCrawler();
    }

    private function iaActive(): ?string
    {
        return static::getContainer()->get(StockReglages::class)->charger()->getFournisseurActif();
    }

    public function testLIaChoisieEstEnregistreeEtLeResultatDuTestSAfficheSousLeChoix(): void
    {
        $this->brancherIa(true, new ResultatTest(true, 'connexion réussie'));

        $page = $this->choisirEtTester(['reglages_ia[fournisseur]' => 'claude']);

        self::assertSame('claude', $this->iaActive());
        self::assertStringContainsString('connexion réussie', $page->filter(self::CADRE_IA.' form .bandeau.ok')->text());
        self::assertSame(StatutEtape::Faite, static::getContainer()->get(SuiviAssistant::class)->statut(EtapeAssistant::Fournisseur));
        self::assertCount(0, $this->client->request('GET', '/reglages')->filter('.bandeau[data-controller="fermer"]'), 'le résultat ne s\'affiche qu\'une fois');
    }

    public function testUnTestEnEchecNeRenvoiePasLApplicationVersLeGuidage(): void
    {
        $this->brancherIa(true, new ResultatTest(false, 'non connectée'));

        $page = $this->choisirEtTester(['reglages_ia[fournisseur]' => 'claude']);

        self::assertStringContainsString('non connectée', $page->filter(self::CADRE_IA.' form [role="alert"]')->text());
        self::assertSame('claude', $this->iaActive());
        self::assertNotSame(StatutEtape::Erreur, static::getContainer()->get(SuiviAssistant::class)->statut(EtapeAssistant::Fournisseur));
    }

    public function testSansIaChoisieLeMessageDitCeQuiSArrete(): void
    {
        $this->brancherIa(false, new ResultatTest(true, 'jamais testée'));

        $page = $this->choisirEtTester(['reglages_ia[fournisseur]' => '']);

        self::assertNull($this->iaActive());
        self::assertStringContainsString('Aucune IA choisie', $page->filter(self::CADRE_IA.' form .bandeau')->text());
        self::assertStringContainsString('IA fictive (non installée)', $page->filter('#reglages_ia_fournisseur')->text());
    }

    public function testUnDelaiRefuseOuvreLesReglagesAvances(): void
    {
        $this->brancherIa(true, new ResultatTest(true, 'ok'));
        self::assertNull($this->client->request('GET', '/reglages')->filter('details.depliant')->attr('open'), 'repliés par défaut');

        $page = $this->choisirEtTester(['reglages_ia[parametres][claude][delai]' => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertNotNull($page->filter('details.depliant')->attr('open'));
    }

    public function testLeDelaiDeRelanceSEnregistreSansToucherALIa(): void
    {
        $this->brancherIa(true, new ResultatTest(true, 'ok'));
        $this->choisirEtTester(['reglages_ia[fournisseur]' => 'claude']);

        $page = $this->client->request('GET', '/reglages');
        $this->client->submit($page->selectButton('Enregistrer')->reduce(static fn (Crawler $b): bool => 'Enregistrer' === trim($b->text()))->form(), ['delai_relance[relanceJours]' => '12']);

        self::assertResponseRedirects('/reglages');
        $suite = $this->client->followRedirect();
        self::assertStringContainsString('Réglages de relance enregistrés', $suite->filter('form[name="delai_relance"] + [role="status"]')->text());
        self::assertCount(1, $suite->filter('[data-controller="fermer"]'), 'pas de second message en haut de page');
        self::assertSame(12,static::getContainer()->get(StockReglages::class)->charger()->getRelanceJours());
        self::assertSame('claude', $this->iaActive());
    }

    public function testLeRappelDesRelancesEstCocheParDefautEtSeDecoche(): void
    {
        $page = $this->client->request('GET', '/reglages');
        self::assertNotNull($page->filter('#delai_relance_rappelRelances')->attr('checked'));
        self::assertCount(1, $page->filter('a[href="#notifications"]:contains("activer les notifications")'), 'aucun appareil abonné');

        $formulaire = $page->selectButton('Enregistrer')->reduce(static fn (Crawler $b): bool => 'Enregistrer' === trim($b->text()))->form();
        $formulaire['delai_relance[rappelRelances]']->untick();
        $this->client->submit($formulaire);

        self::assertResponseRedirects('/reglages');
        self::assertFalse(static::getContainer()->get(StockReglages::class)->charger()->isRappelRelances());
        self::assertNull($this->client->followRedirect()->filter('#delai_relance_rappelRelances')->attr('checked'));
    }

    public function testLesNotificationsSeReglentSurPlace(): void
    {
        $page = $this->client->request('GET', '/reglages');

        $bloc = $page->filter('#notifications [data-controller="notifications-push"]');
        self::assertCount(1, $bloc);
        self::assertStringNotContainsString('carte', (string) $bloc->attr('class'), 'pas de carte dans une carte');
        foreach (['cle', 'creer-cles', 'abonner', 'essai'] as $adresse) {
            self::assertStringStartsWith('/', (string) $bloc->attr('data-notifications-push-'.$adresse.'-url-value'));
        }
        self::assertCount(1, $page->filter('head meta[name="turbo-refresh-scroll"][content="preserve"]'));
    }
}
