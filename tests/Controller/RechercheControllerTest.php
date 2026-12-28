<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Offre;
use App\Offre\RegistreSources;
use App\Recherche\Recherche;
use App\Recherche\RechercheOffreRepository;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use App\Tests\Support\SourceFactice;

/** Écran /recherches : création avec trois intitulés, interrupteur Notifications, liste (R49, R50, R52). Données fictives. */
final class RechercheControllerTest extends WebTestCase
{
    /** Le jeton du formulaire est « sans état » : il demande l'origine de la requête, que le navigateur envoie et pas le client de test. */
    private const ORIGINE = ['HTTP_ORIGIN' => 'http://localhost'];

    private string $dossier;
    private KernelBrowser $client;
    private SourceFactice $source;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-recherches-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = $this->em();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        // Aucune vraie source : enregistrer une recherche la lance tout de suite.
        $this->source = new SourceFactice('adzuna');
        static::getContainer()->set(RegistreSources::class, new RegistreSources([$this->source]));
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

    /** @return list<Recherche> */
    private function recherches(): array
    {
        $this->em()->clear();

        return static::getContainer()->get(RechercheRepository::class)->toutes();
    }

    private function creerDevPhp(): void
    {
        $page = $this->client->request('GET', '/recherches/nouvelle');
        self::assertResponseIsSuccessful();
        $formulaire = $page->selectButton('Enregistrer')->form([
            'recherche[titre]' => 'Dev PHP Exempleville',
            'recherche[intitules]' => "Développeur PHP\n\nDéveloppeur Symfony\n  PHP developer  \ndéveloppeur php",
            'recherche[salaireMin]' => '45000',
            'recherche[salaireMax]' => '60000',
            'recherche[seuilConcordance]' => '65',
        ]);
        $this->client->submit($formulaire, [], self::ORIGINE);
    }

    public function testLeFormulaireCreeUneRechercheAvecTroisIntitulesSurTroisLignes(): void
    {
        $this->creerDevPhp();

        $recherches = $this->recherches();
        self::assertCount(1, $recherches);
        self::assertSame('Dev PHP Exempleville', $recherches[0]->titre());
        self::assertSame(['Développeur PHP', 'Développeur Symfony', 'PHP developer'], $recherches[0]->getIntitules(), 'lignes vides et doublons retirés');
        self::assertSame(65, $recherches[0]->getSeuilConcordance());
        self::assertSame(45000, $recherches[0]->getSalaireMin());
    }

    public function testPlusieursPostesSurUneLigneFormentUneSeuleRechercheEnOu(): void
    {
        $formulaire = $this->client->request('GET', '/recherches/nouvelle')->selectButton('Enregistrer')->form([
            'recherche[titre]' => 'Plusieurs postes',
            'recherche[intitules]' => 'Développeur PHP, Développeur Symfony ou PHP developer',
        ]);
        $this->client->submit($formulaire, [], self::ORIGINE);

        self::assertCount(1, $this->recherches());
        self::assertSame(['Développeur PHP', 'Développeur Symfony', 'PHP developer'], $this->recherches()[0]->getIntitules());
        self::assertSame(['Développeur PHP', 'Développeur Symfony', 'PHP developer'], $this->source->intitulesCherches);
    }

    public function testEnregistrerLanceLaRechercheEtOuvreSesResultats(): void
    {
        // « Plus tard » : sans configuration, /offres renvoie vers le guidage.
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
        $this->creerDevPhp();

        self::assertResponseRedirects('/offres?recherche='.$this->recherches()[0]->getId());
        self::assertSame(['Développeur PHP', 'Développeur Symfony', 'PHP developer'], $this->source->intitulesCherches);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Recherche enregistrée et lancée');
        self::assertSelectorTextSame('h1', 'Offres - Dev PHP Exempleville');
        self::assertSelectorExists('#liste-offres .offre', 'les offres trouvées sont affichées');
    }

    public function testUneRechercheEnPauseEstEnregistreeSansEtreLancee(): void
    {
        // « Plus tard » : sans configuration, /recherches peut renvoyer vers le guidage.
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
        $page = $this->client->request('GET', '/recherches/nouvelle');
        self::assertSelectorExists('#recherche_active[data-action-longue-target="condition"]');
        $formulaire = $page->selectButton('Enregistrer')->form([
            'recherche[titre]' => 'En pause',
            'recherche[intitules]' => 'Développeur PHP',
        ]);
        $formulaire['recherche[active]']->untick();

        $this->client->submit($formulaire, [], self::ORIGINE);

        self::assertResponseRedirects('/recherches');
        self::assertSame([], $this->source->intitulesCherches);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'en pause, elle n\'est pas lancée');
    }

    /** @param array<string, string> $champs */
    private function modifier(array $champs, bool $enPause = false): void
    {
        $page = $this->client->request('GET', '/recherches/'.$this->recherches()[0]->getId().'/modifier');
        $formulaire = $page->selectButton('Enregistrer')->form($champs);
        if ($enPause) {
            $formulaire['recherche[active]']->untick();
        }
        $this->client->submit($formulaire, [], self::ORIGINE);
    }

    /** @return list<string> les intitulés des offres liées à la recherche, triés */
    private function offresDeLaRecherche(): array
    {
        $recherche = $this->recherches()[0];
        $intitules = array_map(static fn (Offre $o): string => $o->getIntitule(), static::getContainer()->get(RechercheOffreRepository::class)->offresDe($recherche));
        sort($intitules);

        return $intitules;
    }

    public function testRetirerUnIntituleRetireSesOffresDeLaRecherche(): void
    {
        $this->creerDevPhp();
        self::assertSame(['Développeur PHP', 'Développeur Symfony', 'PHP developer'], $this->offresDeLaRecherche());

        $this->modifier(['recherche[intitules]' => "Développeur Symfony\nPHP developer"]);

        self::assertSame(['Développeur Symfony', 'PHP developer'], $this->offresDeLaRecherche());
        self::assertCount(3, $this->em()->getRepository(Offre::class)->findAll(), 'l\'offre reste dans la liste complète');
    }

    public function testAjouterUnIntituleOuChangerLeTitreNeRetireRien(): void
    {
        $this->creerDevPhp();

        $this->modifier(['recherche[titre]' => 'Autre titre', 'recherche[intitules]' => "développeur php\nDéveloppeur Symfony\nPHP developer\nLead PHP"]);

        self::assertContains('Lead PHP', $this->offresDeLaRecherche());
        self::assertCount(4, array_unique(array_map('mb_strtolower', $this->offresDeLaRecherche())));
    }

    public function testUneRechercheMiseEnPausePerdAussiLesOffresDesAnciensIntitules(): void
    {
        $this->creerDevPhp();

        $this->modifier(['recherche[intitules]' => 'développeur PHP'], enPause: true);

        self::assertSame(['Développeur PHP'], $this->offresDeLaRecherche());
    }

    public function testUnTitreVideEstRefuse(): void
    {
        $page = $this->client->request('GET', '/recherches/nouvelle');
        $formulaire = $page->selectButton('Enregistrer')->form(['recherche[titre]' => '', 'recherche[intitules]' => 'Développeur PHP']);

        $this->client->submit($formulaire, [], self::ORIGINE);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Donnez un titre à la recherche.');
        self::assertCount(0, $this->recherches());
    }

    public function testLaListeAfficheLeTitreLesIntitulesEtLeLienVersSesOffres(): void
    {
        $this->creerDevPhp();
        $recherche = $this->recherches()[0];

        $page = $this->client->request('GET', '/recherches');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.recherche h2', 'Dev PHP Exempleville');
        self::assertSelectorTextContains('.puces-ou', 'Développeur Symfony');
        self::assertSame('/offres?recherche='.$recherche->getId(), $page->filter('.recherche h2 a')->attr('href'));
        self::assertStringNotContainsString('Lancer maintenant', (string) $this->client->getResponse()->getContent());
    }

    public function testLInterrupteurBasculeLesNotificationsDeLaRecherche(): void
    {
        $this->creerDevPhp();
        $avant = $this->recherches()[0]->isNotifier();
        $page = $this->client->request('GET', '/recherches');
        $formulaire = $page->filter('form.recherche-notifier')->form();

        $this->client->submit($formulaire);

        self::assertResponseRedirects('/recherches');
        self::assertSame(!$avant, $this->recherches()[0]->isNotifier());
    }

    public function testLInterrupteurRefuseUnJetonInvalide(): void
    {
        $this->creerDevPhp();
        $avant = $this->recherches()[0]->isNotifier();
        $id = $this->recherches()[0]->getId();

        $this->client->request('POST', '/recherches/'.$id.'/notifier', ['_token' => 'faux']);

        self::assertSame($avant, $this->recherches()[0]->isNotifier());
    }

    public function testLaSuppressionConfirmeeRetireLaRecherche(): void
    {
        $this->creerDevPhp();
        $page = $this->client->request('GET', '/recherches');
        $formulaire = $page->filter('.recherche form.confirmation')->form();

        $this->client->submit($formulaire);

        self::assertResponseRedirects('/recherches');
        self::assertCount(0, $this->recherches());
    }
}
