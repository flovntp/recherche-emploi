<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/** Le sujet que chaque page propose à la discussion : formulaire caché en fin de page, bouton sur les cartes d'offre. */
final class SujetDesPagesTest extends NavigateurTestCase
{
    private const FORMULAIRE = 'form[data-discussion-page]';

    private Offre $offre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Développeur PHP senior', 'Acme');
    }

    /** @return iterable<string, array{string, string}> */
    public static function pagesEtSujets(): iterable
    {
        yield 'offres' => ['/offres', 'page:offres'];
        yield 'favoris' => ['/favoris', 'page:favoris'];
        yield 'suivi' => ['/suivi', 'page:suivi'];
        yield 'tableau de bord' => ['/tableau-de-bord', 'page:tableau-de-bord'];
        yield 'profil' => ['/profil', 'page:profil'];
        yield 'bibliothèque' => ['/bibliotheque', 'page:cv'];
        yield 'recherches' => ['/recherches', 'page:recherches'];
        yield 'événements' => ['/evenements', 'page:evenements'];
        yield 'exports' => ['/exports', 'page:exports'];
        yield 'réglages' => ['/reglages', 'page:reglages'];
    }

    private function sujetDeLaPage(Crawler $page): string
    {
        return (string) $page->filter(self::FORMULAIRE.' input[name="sujet"]')->attr('value');
    }

    #[DataProvider('pagesEtSujets')]
    public function testLaPageProposeSonSujetDansUnFormulaireUnique(string $adresse, string $sujet): void
    {
        $page = $this->client->request('GET', $adresse);

        self::assertCount(1, $page->filter(self::FORMULAIRE));
        self::assertSame($sujet, $this->sujetDeLaPage($page));
    }

    public function testLeFormulaireVisePOSTDiscussionContexteAvecUnJeton(): void
    {
        $page = $this->client->request('GET', '/offres');

        $formulaire = $page->filter(self::FORMULAIRE);
        self::assertSame('/discussion/contexte', parse_url((string) $formulaire->attr('action'), \PHP_URL_PATH));
        self::assertSame('post', strtolower((string) $formulaire->attr('method')));
        self::assertNotSame('', (string) $formulaire->filter('input[name="_token"]')->attr('value'));
    }

    public function testLePanneauDeLaDiscussionNAjouteAucunSecondFormulaireDePage(): void
    {
        $page = $this->client->request('GET', '/discussion');

        self::assertCount(0, $page->filter(self::FORMULAIRE));
    }

    public function testLaPageDUneOffrePorteLeSujetOffre(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId());

        self::assertSame('offre:'.$this->offre->getId(), $this->sujetDeLaPage($page));
    }

    public function testLaPagePostulerPorteLeSujetOffre(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId().'/postuler');

        self::assertSame('offre:'.$this->offre->getId(), $this->sujetDeLaPage($page));
    }

    public function testLeSuiviDUneCandidatureAvecOffrePorteLeSujetOffre(): void
    {
        $candidature = $this->candidature($this->offre);

        $page = $this->client->request('GET', '/suivi/'.$candidature->getId());

        self::assertSame('offre:'.$this->offre->getId(), $this->sujetDeLaPage($page));
    }

    public function testLeSuiviDUneCandidatureSansOffrePorteLeSujetCandidature(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');

        $page = $this->client->request('GET', '/suivi/'.$candidature->getId());

        self::assertSame('candidature:'.$candidature->getId(), $this->sujetDeLaPage($page));
    }

    #[DataProvider('listesDOffres')]
    public function testChaqueCarteDOffreAUnBoutonDeSujetSansFormulairePropre(string $adresse): void
    {
        $this->client->submit($this->client->request('GET', '/offres')->filter('#favori-'.$this->offre->getId())->form());
        $page = $this->client->request('GET', $adresse);

        $bouton = $page->filter('button[data-discussion-sujet="offre:'.$this->offre->getId().'"]');
        self::assertCount(1, $bouton);
        self::assertNull($bouton->closest('form'), 'le bouton n\'a pas de formulaire à lui');
    }

    /** @return iterable<string, array{string}> */
    public static function listesDOffres(): iterable
    {
        yield 'offres' => ['/offres'];
        yield 'favoris' => ['/favoris'];
    }

    public function testLaPageDUneOffreSeuleNAPasDeBoutonDeCarte(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId());

        self::assertCount(0, $page->filter('button[data-discussion-sujet]'));
    }

    public function testLeSuiviDUneCandidatureNAPasDeBoutonDeCarte(): void
    {
        $candidature = $this->candidature($this->offre);

        $page = $this->client->request('GET', '/suivi/'.$candidature->getId());

        self::assertCount(0, $page->filter('button[data-discussion-sujet]'));
    }
}
