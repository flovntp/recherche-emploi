<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\StatutCandidature;
use App\Ia\RegistreFournisseurs;
use App\Ia\ReglagesIa;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Profil\Profil;
use App\Reglages\StockReglages;
use App\Profil\ProfilHydrateur;
use App\Tests\Profil\ProfilTest;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Base des tests HTTP du suivi, des cartes d'offre et de Postuler : client, dossier de données temporaire, schéma, guidage
 * passé (« plus tard »), IA factice et profil fictif. Données fictives seulement (Acme, Camille Exemple).
 */
abstract class NavigateurTestCase extends WebTestCase
{
    protected const TURBO = ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html'];

    protected KernelBrowser $client;
    protected FournisseurFactice $ia;
    private string $dossier;
    private StockReglages $reglagesIa;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-navigateur-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->client = static::createClient();
        $this->client->disableReboot();
        (new SchemaTool($this->em()))->createSchema($this->em()->getMetadataFactory()->getAllMetadata());
        $this->ia = $this->creerFournisseur();
        $this->reglagesIa = Montage::stockReglages($this->ia->identifiant());
        static::getContainer()->set(RegistreFournisseurs::class, new RegistreFournisseurs([$this->ia], new ReglagesIa($this->reglagesIa)));
        $this->choisirIa($this->ia->identifiant());
        // « Plus tard » : sans configuration, /offres renvoie vers le guidage.
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
    }

    /** Le fournisseur d'IA de ce test : un faux sans outils par défaut (à redéfinir pour un faux avec MCP). */
    protected function creerFournisseur(): FournisseurFactice
    {
        return new FournisseurFactice();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    /** Le DATA_DIR temporaire de ce test. */
    protected function dossierDonnees(): string
    {
        return $this->dossier;
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /** Les prochaines réponses de l'IA factice, dans l'ordre. @param list<mixed> $reponses */
    protected function reponsesIa(array $reponses): void
    {
        $this->ia->preparer($reponses);
    }

    /** Aucune IA choisie dans Réglages (ni pour le registre de test, ni en base). */
    protected function sansIa(): void
    {
        $this->reglagesIa->charger()->setFournisseurActif(null);
        $this->choisirIa(null);
    }

    private function choisirIa(?string $identifiant): void
    {
        $stock = static::getContainer()->get(StockReglages::class);
        $stock->charger()->setFournisseurActif($identifiant);
        $stock->enregistrer();
    }

    protected function profilCamille(): void
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());
        $this->em()->persist($profil);
        $this->em()->flush();
    }

    protected function offre(string $intitule = 'Développeur PHP', string $entreprise = 'Acme', string $id = '1', ?string $url = 'https://exemple.test/annonce/1'): Offre
    {
        $brute = new OffreBrute('jobicy', $id, $intitule, $entreprise, remote: true, url: $url, description: 'Vous développez des API PHP.');

        return static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0];
    }

    /** Une candidature suivie (pour cette offre si elle est donnée), avec ce statut et cette variante. */
    protected function candidature(?Offre $offre = null, StatutCandidature $statut = StatutCandidature::AEnvoyer, ?VarianteCv $variante = null, string $entreprise = 'Acme', string $intitule = 'Développeur PHP'): Candidature
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = $entreprise;
        $donnees->intitule = $intitule;
        $donnees->statut = $statut;
        $donnees->lien = 'https://exemple.test/annonce/1';
        $donnees->source = 'Jobicy';
        $donnees->localisation = 'Télétravail';

        return static::getContainer()->get(MiseAJourCandidature::class)->creer($donnees, $offre, $variante);
    }

    protected function bibliotheque(): BibliothequeCv
    {
        return static::getContainer()->get(BibliothequeCv::class);
    }

    /** Un métier avec son CV de base : consomme une réponse de l'IA factice. */
    protected function metierAvecCv(string $libelle = 'Développeur PHP'): Metier
    {
        return $this->bibliotheque()->creerMetier($libelle);
    }

    /** Un CV adapté et sa lettre pour cette offre : consomme une réponse de l'IA factice. */
    protected function variante(Metier $metier, Offre $offre, string $instructions = ''): VarianteCv
    {
        return $this->bibliotheque()->postuler($metier, $offre, $instructions);
    }

    /** Un métier avec son CV de base, la réponse de l'IA étant préparée ici. */
    protected function metierPret(string $libelle = 'Développeur PHP'): Metier
    {
        $this->reponsesIa([BibliothequeCvTest::reponseBase()]);

        return $this->metierAvecCv($libelle);
    }

    /** Un CV adapté et sa lettre pour cette offre, la réponse de l'IA étant préparée ici. */
    protected function varianteGeneree(Metier $metier, Offre $offre, string $instructions = ''): VarianteCv
    {
        $this->reponsesIa([BibliothequeCvTest::reponseVariante()]);

        return $this->variante($metier, $offre, $instructions);
    }

    /** Le jeton CSRF de Postuler, lu dans la page de l'offre. */
    protected function jetonPostuler(Offre $offre): string
    {
        $page = $this->client->request('GET', '/offres/'.$offre->getId().'/postuler');

        return (string) $page->filter('input[name="_token"]')->first()->attr('value');
    }

    /** Le chemin (sans fragment) de la redirection reçue. */
    protected function cheminRedirige(): string
    {
        return (string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_PATH);
    }

    protected function redirection(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function contenu(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function cadre(Crawler $page, Offre $offre): Crawler
    {
        return $page->filter('turbo-frame#postuler-'.$offre->getId());
    }
}
