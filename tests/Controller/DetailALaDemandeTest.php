<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Recherche\Recherche;
use App\Recherche\RechercheOffre;
use App\Reglages\StockReglages;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/** « Pourquoi ce score » : chargé à la demande dans /offres et /favoris, en entier dans la page d'une offre ou d'une candidature. */
final class DetailALaDemandeTest extends NavigateurTestCase
{
    use ClockSensitiveTrait;

    private const CADRE = 'details.detail-concordance turbo-frame[loading="lazy"]';

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $offre = $this->offre();
        $offre->mettreEnFavori(new \DateTimeImmutable('2026-12-27 10:00:00'));
        $this->analyser($offre, 70);
        $this->id = (int) $offre->getId();
    }

    private function analyser(Offre $offre, int $score): void
    {
        $analyse = new AnalyseConcordance($offre, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $analyse->remplacer($score, [], [], [['libelle' => 'Symfony', 'etat' => 'absente', 'couvertePar' => null]], 'profil', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em()->persist($analyse);
        $this->em()->flush();
    }

    /** Une recherche enregistrée qui a trouvé l'offre du test. */
    private function recherche(int $seuil): int
    {
        $recherche = new Recherche();
        $recherche->setIntitules(['Développeur PHP']);
        $recherche->setSeuilConcordance($seuil);
        $this->em()->persist($recherche);
        $this->em()->persist(new RechercheOffre($recherche, $this->em()->find(Offre::class, $this->id), new \DateTimeImmutable('2026-12-27 09:00:00')));
        $this->em()->flush();

        return (int) $recherche->getId();
    }

    /** Le panneau tel que le cadre le demande : la route à la demande, avec l'en-tête Turbo-Frame. */
    private function panneau(string $requete = ''): Crawler
    {
        return $this->client->request('GET', '/offres/'.$this->id.'/concordance'.$requete, [], [], ['HTTP_TURBO_FRAME' => 'concordance-panneau-'.$this->id]);
    }

    /** @return array<string, mixed> */
    private function parametresDe(Crawler $cadre): array
    {
        $adresse = (string) $cadre->attr('src');
        self::assertSame('/offres/'.$this->id.'/concordance', parse_url($adresse, \PHP_URL_PATH));
        parse_str((string) parse_url($adresse, \PHP_URL_QUERY), $parametres);

        return $parametres;
    }

    /** @return iterable<string, array{string}> */
    public static function listes(): iterable
    {
        yield 'la liste des offres' => ['/offres'];
        yield 'les favoris' => ['/favoris'];
    }

    #[DataProvider('listes')]
    public function testLaListeNePorteNiLesCompetencesNiLeFormulaireDuPanneau(string $adresse): void
    {
        $page = $this->client->request('GET', $adresse);

        self::assertCount(0, $page->filter('li.competence'));
        self::assertCount(0, $page->filter('form[action="/profil/competences"]'));
        self::assertCount(0, $page->filter('#concordance-panneau-'.$this->id.' ul.competences'));
    }

    #[DataProvider('listes')]
    public function testLaListePorteUnCadreParesseuxVersLaRouteDuPanneau(string $adresse): void
    {
        $cadre = $this->client->request('GET', $adresse)->filter(self::CADRE);

        self::assertCount(1, $cadre);
        self::assertSame('concordance-panneau-'.$this->id, $cadre->attr('id'));
        self::assertSame('concordance-'.$this->id, $cadre->attr('target'));
        self::assertCount(1, $cadre->filter('a.detail-relance'), 'lien de secours sans JavaScript');
    }

    public function testLaListeDesOffresDemandeLePanneauSansRechercheNiOrigine(): void
    {
        $parametres = $this->parametresDe($this->client->request('GET', '/offres')->filter(self::CADRE));

        self::assertArrayNotHasKey('recherche', $parametres);
        self::assertArrayNotHasKey('depuis', $parametres);
    }

    public function testLaListeDUneRechercheDemandeLePanneauAvecCetteRecherche(): void
    {
        $recherche = $this->recherche(60);

        $parametres = $this->parametresDe($this->client->request('GET', '/offres?recherche='.$recherche)->filter(self::CADRE));

        self::assertSame((string) $recherche, (string) $parametres['recherche']);
        self::assertArrayNotHasKey('depuis', $parametres);
    }

    public function testLesFavorisDemandentLePanneauAvecDepuisFavoris(): void
    {
        $parametres = $this->parametresDe($this->client->request('GET', '/favoris')->filter(self::CADRE));

        self::assertSame('favoris', $parametres['depuis']);
    }

    public function testLaPageDUneOffreAGardeLePanneauEnEntier(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->id);

        self::assertCount(1, $page->filter('div#concordance-panneau-'.$this->id.' ul.competences li.competence'));
        self::assertCount(1, $page->filter('div#concordance-panneau-'.$this->id.' form[action="/profil/competences"]'));
        self::assertCount(0, $page->filter('#concordance-panneau-'.$this->id.'[src]'));
    }

    public function testLaPageDUneCandidatureAGardeLePanneauEnEntier(): void
    {
        $candidature = $this->candidature($this->em()->find(Offre::class, $this->id));

        $page = $this->client->request('GET', '/suivi/'.$candidature->getId());

        self::assertCount(1, $page->filter('div#concordance-panneau-'.$this->id.' ul.competences li.competence'));
        self::assertCount(1, $page->filter('div#concordance-panneau-'.$this->id.' form[action="/profil/competences"]'));
        self::assertCount(0, $page->filter('#concordance-panneau-'.$this->id.'[src]'));
    }

    public function testLaRouteRendUnCadreDeMemeIdentifiantSansLaMiseEnPage(): void
    {
        $page = $this->panneau();

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('turbo-frame#concordance-panneau-'.$this->id));
        self::assertCount(0, $page->filter('nav'));
    }

    public function testLaRouteRendLesCompetencesEtLeFormulaireDAjout(): void
    {
        $page = $this->panneau();

        self::assertCount(1, $page->filter('li.competence'));
        self::assertStringContainsString('Symfony', $page->filter('li.competence')->text());
        self::assertCount(1, $page->filter('form[action="/profil/competences"]'));
    }

    public function testLaRouteSansOrigineNePorteAucunChampDepuis(): void
    {
        $page = $this->panneau();

        self::assertCount(0, $page->filter('input[name="depuis"]'));
    }

    /** @return iterable<string, array{string}> */
    public static function originesAcceptees(): iterable
    {
        yield 'suivi' => ['suivi'];
        yield 'favoris' => ['favoris'];
        yield 'offre' => ['offre'];
    }

    #[DataProvider('originesAcceptees')]
    public function testLesOriginesDeLaListeBlancheSontGardeesDansLeFormulaire(string $depuis): void
    {
        $page = $this->panneau('?depuis='.$depuis);

        self::assertSame($depuis, $page->filter('form[action="/profil/competences"] input[name="depuis"]')->attr('value'));
    }

    public function testLeSeuilDeLaRechercheAuDessusDuScoreEstDitDansLePanneau(): void
    {
        $recherche = $this->recherche(80);

        $this->panneau('?recherche='.$recherche);

        self::assertStringContainsString('sous votre seuil de 80 %', mb_strtolower($this->contenu()));
    }

    public function testSousLeScoreLePanneauNeParlePasDeSeuil(): void
    {
        $recherche = $this->recherche(50);

        $this->panneau('?recherche='.$recherche);

        self::assertStringNotContainsString('sous votre seuil', mb_strtolower($this->contenu()));
    }

    public function testSansEnTeteTurboFrameLaRouteRedirigeVersLaPageDeLOffre(): void
    {
        $this->client->request('GET', '/offres/'.$this->id.'/concordance');

        self::assertResponseRedirects('/offres/'.$this->id);
    }

    public function testSansEnTeteLaRedirectionGardeUneRechercheExistante(): void
    {
        $recherche = $this->recherche(60);

        $this->client->request('GET', '/offres/'.$this->id.'/concordance?recherche='.$recherche);

        self::assertResponseRedirects('/offres/'.$this->id.'?recherche='.$recherche);
    }

    public function testSansEnTeteLaRedirectionOublieUneRechercheInconnue(): void
    {
        $this->client->request('GET', '/offres/'.$this->id.'/concordance?recherche=9999');

        self::assertResponseRedirects('/offres/'.$this->id);
    }

    public function testSansAnalyseLaRouteAvecEnTeteEstIntrouvable(): void
    {
        $autre = $this->offre('Architecte IA', 'Globex', '2', 'https://exemple.test/annonce/2');
        $id = (int) $autre->getId();

        $this->client->request('GET', '/offres/'.$id.'/concordance', [], [], ['HTTP_TURBO_FRAME' => 'concordance-panneau-'.$id]);

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function requetesBizarres(): iterable
    {
        yield 'depuis en tableau' => ['?depuis[]=x'];
        yield 'depuis inventé' => ['?depuis=pirate'];
        yield 'recherche inconnue' => ['?recherche=9999'];
    }

    #[DataProvider('requetesBizarres')]
    public function testUneRequeteBizarreNeDonnePasDErreurNiDeChampDepuis(string $requete): void
    {
        $page = $this->panneau($requete);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('li.competence'));
        self::assertCount(0, $page->filter('input[name="depuis"]'));
    }

    #[DataProvider('requetesBizarres')]
    public function testUneRequeteBizarreSansEnTeteRedirigeSansErreur(string $requete): void
    {
        $this->client->request('GET', '/offres/'.$this->id.'/concordance'.$requete);

        self::assertTrue($this->client->getResponse()->isRedirect());
        self::assertStringStartsWith('/offres/'.$this->id, $this->cheminRedirige());
    }

    /** Comme sur /offres : une demande invalide, pas une panne. */
    public function testUneRechercheNonNumeriqueEstRefusee(): void
    {
        $this->panneau('?recherche=abc');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/offres/'.$this->id.'/concordance?recherche=abc');
        self::assertResponseStatusCodeSame(400);
    }

    public function testOuvrirUnDetailNeComptePasPourUneVisiteDeLaListe(): void
    {
        // Dans le fuseau de l'appli : l'horloge commune aux tests peut être en UTC, et la visite relue en base aurait alors une heure de plus.
        self::mockTime(new \DateTimeImmutable('2026-12-30 10:00:00', new \DateTimeZone('Europe/Paris')));
        $this->client->request('GET', '/offres');
        $avant = $this->visite();

        $this->client->request('GET', '/offres/'.$this->id);
        $this->panneau();

        self::assertEquals($avant, $this->visite(), 'ni la page d\'une offre ni le panneau ne touchent à la visite de la liste');
        $page = $this->client->request('GET', '/offres');
        self::assertCount(1, $page->filter('#offre-'.$this->id.'[data-nouvelle]'), 'l\'offre est encore « Nouvelle »');
    }

    /** @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable} la référence et le dernier accès, relus en base */
    private function visite(): array
    {
        $this->em()->clear();
        $reglages = static::getContainer()->get(StockReglages::class)->charger();

        return [$reglages->getVisiteOffresReference(), $reglages->getVisiteOffresDernierAcces()];
    }
}
