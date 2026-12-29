<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\CandidatureRepository;
use App\Controller\ConcordanceController;
use App\Ia\FournisseurIa;
use App\Offre\Concordance\AjouteurCompetence;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use App\Offre\RetourCarte;
use App\Profil\Profil;
use App\Recherche\FiltresRecherche;
use App\Recherche\Recherche;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\ConvertisseurFixe;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\JetonsFictifs;
use App\Tests\Support\Montage;
use App\Tests\Support\ReponsesConcordance;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** Calcul de concordance et ajout de compétence, contrôleur appelé directement (jeton CSRF fictif, aucun réseau). */
final class ConcordanceControllerTest extends BaseDeDonneesTestCase
{
    private Profil $profil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profil = $this->profilRenseigne();
    }

    /** @param array<string, string> $serveur */
    private function requete(array $champs, string $jeton = JetonsFictifs::VALIDE, array $serveur = []): Request
    {
        $requete = Request::create('/action', 'POST', $champs + ['_token' => $jeton], [], [], $serveur);
        $requete->setSession(new Session(new MockArraySessionStorage()));

        return $requete;
    }

    /** @param array<string, string> $serveur */
    private function requeteTurbo(array $champs, string $jeton = JetonsFictifs::VALIDE, array $serveur = []): Request
    {
        $requete = $this->requete($champs, $jeton, $serveur + ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html']);
        $requete->setFormat('turbo_stream', 'text/vnd.turbo-stream.html');

        return $requete;
    }

    private function controleur(Request $requete, ?FournisseurIa $fournisseur = null): ConcordanceController
    {
        $routes = new RouteCollection();
        $routes->add('offres', new Route('/offres'));
        $pile = static::getContainer()->get('request_stack'); // celle de Twig : csrf_token() y lit la session
        $pile->push($requete);
        $conteneur = new Container();
        $conteneur->set('security.csrf.token_manager', new JetonsFictifs());
        $conteneur->set('request_stack', $pile);
        $conteneur->set('router', new UrlGenerator($routes, new RequestContext()));
        $conteneur->set('twig', static::getContainer()->get('twig'));
        $stock = Montage::stockProfil($this->profil);
        $doctrine = static::getContainer()->get('doctrine');
        $controleur = new ConcordanceController(
            $this->evaluateurIa($fournisseur, $this->profil),
            new AjouteurCompetence($stock, $this->analyses(), $this->em),
            $this->recherches(),
            new FiltresRecherche(new ConvertisseurFixe()),
            new RetourCarte(new CandidatureRepository($doctrine), new OffreRepository($doctrine), new UrlGenerator($routes, new RequestContext())),
        );
        $controleur->setContainer($conteneur);

        return $controleur;
    }

    /** @return array<string, list<string>> */
    private function flashes(Request $requete): array
    {
        return $requete->getSession()->getFlashBag()->peekAll();
    }

    /** @param list<array{libelle: string, etat: string, couvertePar: ?string}> $competences */
    private function analyser(Offre $offre, array $competences): AnalyseConcordance
    {
        $analyse = new AnalyseConcordance($offre, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $analyse->remplacer(70, [], [], $competences, 'profil', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em->persist($analyse);
        $this->em->flush();

        return $analyse;
    }

    public function testCalculerAvecUnJetonInvalideEstRefuse(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $fournisseur = new FournisseurFactice([]); // un appel ferait lever une LogicException
        $requete = $this->requete([], 'mauvais-jeton');

        $reponse = $this->controleur($requete, $fournisseur)->calculer($requete, $offre);

        self::assertSame([], $fournisseur->prompts);
        self::assertSame([], $this->analyses()->toutes());
        self::assertArrayHasKey('erreur', $this->flashes($requete));
        self::assertSame('/offres#offre-'.$offre->getId(), $reponse->headers->get('Location'));
    }

    public function testCalculerRecalculeEtGardeLaRecherche(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $requete = $this->requete([], serveur: ['HTTP_REFERER' => 'http://localhost/offres?recherche=7&texte=php']);

        $reponse = $this->controleur($requete, new FournisseurFactice([ReponsesConcordance::pour([$offre], 72)]))->calculer($requete, $offre);

        self::assertSame(72, $this->analyses()->pourOffre($offre)?->getScore());
        self::assertSame(['Concordance calculée : 72 %.'], $this->flashes($requete)['succes']);
        self::assertSame('/offres?recherche=7#offre-'.$offre->getId(), $reponse->headers->get('Location'));
    }

    public function testCalculerSansFournisseurLExpliqueDansUnFlash(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $requete = $this->requete([]);

        $this->controleur($requete, null)->calculer($requete, $offre);

        self::assertStringContainsString('Aucun fournisseur d\'IA', $this->flashes($requete)['erreur'][0]);
        self::assertSame([], $this->analyses()->toutes());
    }

    public function testAjouterUneCompetenceAvecUnJetonInvalideEstRefuse(): void
    {
        $requete = $this->requete(['competence' => 'Symfony', 'offre' => '1'], 'mauvais-jeton');

        $this->controleur($requete)->ajouterCompetence($requete);

        self::assertSame(['PHP', 'framework PHP'], $this->profil->getCompetences());
        self::assertArrayHasKey('erreur', $this->flashes($requete));
    }

    public function testAjouterUneCompetenceSansDoublon(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        foreach (['Symfony', ' symfony ', 'php'] as $libelle) {
            $requete = $this->requete(['competence' => $libelle, 'offre' => (string) $offre->getId()]);
            $this->controleur($requete)->ajouterCompetence($requete);
        }

        self::assertSame(['PHP', 'framework PHP', 'Symfony'], $this->profil->getCompetences());
    }

    public function testAjouterUneCompetencePasseLesAnalysesAAjoutee(): void
    {
        [$a, $b, $c] = $this->offresEnregistrees(3);
        $this->analyser($a, [['libelle' => 'Symfony', 'etat' => 'absente', 'couvertePar' => null], ['libelle' => 'Docker', 'etat' => 'absente', 'couvertePar' => null]]);
        $this->analyser($b, [['libelle' => 'SYMFONY', 'etat' => 'proche', 'couvertePar' => 'framework PHP']]);
        $this->analyser($c, [['libelle' => 'Symfony', 'etat' => 'couverte', 'couvertePar' => 'framework PHP']]);
        $requete = $this->requete(['competence' => 'Symfony', 'offre' => (string) $a->getId()]);

        $reponse = $this->controleur($requete, new FournisseurFactice([]))->ajouterCompetence($requete); // aucun appel à l'IA

        $this->em->clear();
        $analyses = $this->analyses();
        self::assertSame('ajoutee', $analyses->pourOffre($this->em->find(Offre::class, $a->getId()))->getCompetences()[0]['etat']);
        self::assertSame('absente', $analyses->pourOffre($this->em->find(Offre::class, $a->getId()))->getCompetences()[1]['etat'], 'une autre compétence ne change pas');
        self::assertSame('ajoutee', $analyses->pourOffre($this->em->find(Offre::class, $b->getId()))->getCompetences()[0]['etat']);
        self::assertSame('couverte', $analyses->pourOffre($this->em->find(Offre::class, $c->getId()))->getCompetences()[0]['etat'], 'une compétence déjà couverte reste telle quelle');
        self::assertSame(['« Symfony » ajoutée à votre profil.'], $this->flashes($requete)['succes']);
        self::assertSame('/offres#offre-'.$a->getId(), $reponse->headers->get('Location'));
    }

    public function testAjouterUneCompetenceDepuisTurboRepondEnStreamSansRecharger(): void
    {
        [$a, $b] = $this->offresEnregistrees(2);
        $this->analyser($a, [['libelle' => 'C# "avancé"', 'etat' => 'absente', 'couvertePar' => null]]);
        $this->analyser($b, [['libelle' => 'c# "AVANCÉ"', 'etat' => 'proche', 'couvertePar' => 'PHP']]);
        $requete = $this->requeteTurbo(['competence' => 'C# "avancé"', 'offre' => (string) $a->getId()]);

        $reponse = $this->controleur($requete)->ajouterCompetence($requete);

        self::assertSame(200, $reponse->getStatusCode());
        $corps = (string) $reponse->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" targets=\'li.competence[data-competence="c\\23 \\20 \\22 avanc\\E9 \\22 "]\'>', $corps, 'sélecteur échappé pour le CSS, libellé normalisé');
        self::assertStringContainsString('Ajoutée à votre profil', $corps);
        self::assertStringNotContainsString('Ajouter à mon profil', $corps);
        self::assertSame([], $this->flashes($requete), 'pas de message gardé pour la page suivante');
        self::assertContains('C# "avancé"', $this->profil->getCompetences());
    }

    public function testRecalculerDepuisTurboMetLOffreAJourSurPlaceSansToucherAuDepliant(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $this->analyser($offre, []);
        $recherche = new Recherche();
        $recherche->setIntitules(['Développeur PHP']);
        $recherche->setSeuilConcordance(60);
        $this->em->persist($recherche);
        $this->em->flush();
        $requete = $this->requeteTurbo([], serveur: ['HTTP_REFERER' => 'http://localhost/offres?recherche='.$recherche->getId()]);

        $reponse = $this->controleur($requete, new FournisseurFactice([ReponsesConcordance::pour([$offre], 42)]))->calculer($requete, $offre);

        self::assertSame(200, $reponse->getStatusCode());
        $corps = (string) $reponse->getContent();
        self::assertStringContainsString('Concordance 42 %', $corps);
        [, $resume] = explode('<turbo-stream action="update" target="offre-resume-'.$offre->getId().'">', $corps);
        self::assertStringContainsString('Vous développeriez des API en PHP.', strstr($resume, '</turbo-stream>', true));
        self::assertStringContainsString('Sous votre seuil (60 %)', $corps);
        [, $panneau] = explode('<turbo-stream action="update" target="concordance-panneau-'.$offre->getId().'">', $corps);
        self::assertStringNotContainsString('<details', strstr($panneau, '</turbo-stream>', true), 'le dépliant déjà affiché garde son état');
        self::assertStringContainsString('<turbo-stream action="replace" target="concordance-initiale-'.$offre->getId().'">', $corps, 'premier calcul : le dépliant apparaît');
        self::assertSame([], $this->flashes($requete));
    }

    public function testUneErreurDepuisTurboSAfficheDansLOffre(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $sansFournisseur = $this->requeteTurbo([]);
        $mauvaisJeton = $this->requeteTurbo(['competence' => 'Symfony', 'offre' => (string) $offre->getId()], 'mauvais-jeton');

        $echec = $this->controleur($sansFournisseur)->calculer($sansFournisseur, $offre);
        $refus = $this->controleur($mauvaisJeton)->ajouterCompetence($mauvaisJeton);

        self::assertSame([502, 403], [$echec->getStatusCode(), $refus->getStatusCode()]);
        foreach ([$echec, $refus] as $reponse) {
            self::assertStringContainsString('target="concordance-message-'.$offre->getId().'"', (string) $reponse->getContent());
        }
        self::assertStringContainsString('Aucun fournisseur', (string) $echec->getContent());
        self::assertSame([], $this->flashes($sansFournisseur) + $this->flashes($mauvaisJeton));
    }
}
