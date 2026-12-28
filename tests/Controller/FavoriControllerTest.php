<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Candidature\StatutCandidature;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/** Cœur d'une offre, écran /favoris, Écarter et Rétablir. Offres fictives. */
final class FavoriControllerTest extends WebTestCase
{
    private const TURBO = ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html'];

    private string $dossier;
    private KernelBrowser $client;
    private Offre $premiere;
    private Offre $seconde;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-favoris-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = $this->em();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        [$this->premiere, $this->seconde] = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([
            new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, description: 'Accroche une'),
            new OffreBrute('jobicy', '2', 'Développeur Symfony', 'Fictiva', remote: true, description: 'Accroche deux'),
        ], new \DateTimeImmutable())->offres;
        // « Plus tard » : sans configuration, /offres renvoie vers le guidage.
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /**
     * Touche le cœur de l'offre, comme sur cette page.
     *
     * @param array<string, string> $serveur
     */
    private function toucherLeCoeur(Offre $offre, string $page = '/offres', array $serveur = self::TURBO): void
    {
        $formulaire = $this->client->request('GET', $page)->filter('#favori-'.$offre->getId())->form();
        $this->client->submit($formulaire, [], $serveur);
    }

    public function testLeCoeurAjouteLOffreAuxFavorisSansRechargerLaPage(): void
    {
        $this->toucherLeCoeur($this->premiere);

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/vnd.turbo-stream.html', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $flux = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('target="favori-'.$this->premiere->getId().'"', $flux);
        self::assertStringContainsString('aria-pressed="true"', $flux);

        $favoris = $this->client->request('GET', '/favoris');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $favoris->filter('.offre'));
        self::assertSelectorTextContains('.offre h2', 'Développeur PHP');
        self::assertSame('1', $this->client->request('GET', '/offres')->filter('#favoris-nombre')->text());
    }

    public function testRetoucherLeCoeurRetireLOffre(): void
    {
        $this->toucherLeCoeur($this->premiere);
        $this->toucherLeCoeur($this->premiere, '/favoris');

        self::assertCount(0, $this->client->request('GET', '/favoris')->filter('.offre'));
        self::assertSelectorTextContains('body', 'Aucun favori');
    }

    public function testLeCoeurAjouteLOffreAuSuiviUneSeuleFoisEtLeRetirerLYLaisse(): void
    {
        $this->toucherLeCoeur($this->premiere);
        $this->toucherLeCoeur($this->premiere, '/favoris');
        $this->toucherLeCoeur($this->premiere);

        $candidatures = $this->em()->getRepository(Candidature::class)->findAll();
        self::assertCount(1, $candidatures);
        self::assertSame('Développeur PHP', $candidatures[0]->getIntitule());
        self::assertSame(StatutCandidature::AEnvoyer, $candidatures[0]->getStatut());
        self::assertSame($this->premiere->getId(), $candidatures[0]->getOffre()?->getId());
    }

    public function testSansTurboLeCoeurRameneALOffre(): void
    {
        $this->toucherLeCoeur($this->premiere, serveur: []);

        self::assertResponseRedirects('/offres#offre-'.$this->premiere->getId());
    }

    public function testUnJetonInvalideNeChangeRien(): void
    {
        $this->client->request('POST', '/offres/'.$this->premiere->getId().'/favori', ['_token' => 'faux', 'favori' => '1'], [], self::TURBO);

        self::assertResponseRedirects('/offres');
        self::assertCount(0, $this->client->request('GET', '/favoris')->filter('.offre'));
    }

    public function testUnFavoriExpireResteEtLeDernierAjoutePasseEnTete(): void
    {
        $offres = $this->em()->getRepository(Offre::class); // relues : les requêtes du setUp ont détaché celles du test
        $premiere = $offres->find($this->premiere->getId());
        $premiere->mettreEnFavori(new \DateTimeImmutable('2026-12-01'));
        $premiere->setExpiree(true);
        $offres->find($this->seconde->getId())->mettreEnFavori(new \DateTimeImmutable('2026-12-02'));
        $this->em()->flush();

        $page = $this->client->request('GET', '/favoris');

        self::assertSame(['Développeur Symfony', 'Développeur PHP'], $page->filter('.offre h2')->each(static fn ($h) => $h->text()));
        self::assertSelectorTextContains('#offre-'.$this->premiere->getId(), 'Expirée');
    }

    public function testUneOffreNePeutPasEtreEcarteeEtFavorite(): void
    {
        $this->premiere->mettreEnFavori(new \DateTimeImmutable());
        $this->premiere->setEcartee(true);
        self::assertFalse($this->premiere->isFavori());

        $this->premiere->mettreEnFavori(new \DateTimeImmutable());
        self::assertFalse($this->premiere->isEcartee());
    }

    public function testLeChevronDeRetourMeneALEcranParent(): void
    {
        $retour = $this->client->request('GET', '/recherches/nouvelle')->filter('.barre [data-retour]');

        self::assertSame('/recherches', $retour->attr('href'));
        self::assertSame('Retour : Recherches enregistrées', trim($retour->text()));
        self::assertNull($retour->attr('hidden'));
    }

    public function testUnEcranDuMenuNAPasDeChevronDeRetour(): void
    {
        $page = $this->client->request('GET', '/offres');

        self::assertNotNull($page->filter('.barre [data-retour]')->attr('hidden'));
        self::assertCount(1, $page->filter('.nav a[data-onglet][href="/offres"]'));
        self::assertCount(1, $page->filter('.nav a[data-onglet][href="/favoris"]'));
        self::assertNotNull($this->client->request('GET', '/favoris')->filter('.barre [data-retour]')->attr('hidden'));
    }

    /** @param array<string, string> $serveur */
    private function envoyerLeBouton(string $page, Offre $offre, string $action, array $serveur = self::TURBO): void
    {
        $formulaire = $this->client->request('GET', $page)->filter('form[action="/offres/'.$offre->getId().'/'.$action.'"]')->form();
        $this->client->submit($formulaire, [], $serveur);
    }

    public function testEcarterRetireLaCarteSansRechargerLaPage(): void
    {
        $this->toucherLeCoeur($this->premiere);
        $this->envoyerLeBouton('/offres', $this->premiere, 'ecarter');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/vnd.turbo-stream.html', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $flux = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('action="remove" target="offre-'.$this->premiere->getId().'"', $flux);
        self::assertStringNotContainsString('filtres-nombre', $flux, 'une offre écartée quitte les favoris : plus de pastille');

        $page = $this->client->request('GET', '/offres');
        self::assertSame(['Développeur Symfony'], $page->filter('.offre h2')->each(static fn ($h) => $h->text()));
        self::assertSame('1 offre', $page->filter('[data-compte="offres"]')->text());
    }

    public function testRetablirRetireLaCarteDesOffresEcartees(): void
    {
        $this->envoyerLeBouton('/offres', $this->premiere, 'ecarter');
        $this->envoyerLeBouton('/offres?ecartees=1', $this->premiere, 'retablir');

        self::assertStringContainsString('action="remove" target="offre-'.$this->premiere->getId().'"', (string) $this->client->getResponse()->getContent());
        self::assertCount(2, $this->client->request('GET', '/offres')->filter('.offre'));
    }

    public function testSansTurboEcarterRameneALaListe(): void
    {
        $this->envoyerLeBouton('/offres', $this->premiere, 'ecarter', []);

        self::assertResponseRedirects('/offres');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.bandeau', 'Offre écartée.');
    }

    public function testEcarterAvecUnJetonInvalideNeChangeRien(): void
    {
        $this->client->request('POST', '/offres/'.$this->premiere->getId().'/ecarter', ['_token' => 'faux'], [], self::TURBO);

        self::assertResponseRedirects('/offres');
        self::assertCount(2, $this->client->request('GET', '/offres')->filter('.offre'));
    }
}
