<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Recherche\Recherche;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Form;

/** La page d'une offre seule (ouverte depuis une notification) : retour vers la recherche, écarter et rétablir y restent. */
final class OffreSeuleTest extends NavigateurTestCase
{
    private int $offreId;
    private int $rechercheId;
    private string $titreRecherche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offreId = (int) $this->offre()->getId();
        $recherche = new Recherche();
        $recherche->setIntitules(['Développeur PHP']);
        $this->em()->persist($recherche);
        $this->em()->flush();
        $this->rechercheId = (int) $recherche->getId();
        $this->titreRecherche = $recherche->titre();
    }

    private function adresse(bool $avecRecherche = true): string
    {
        return '/offres/'.$this->offreId.($avecRecherche ? '?recherche='.$this->rechercheId : '');
    }

    private function formulaire(string $page, string $selecteur): Form
    {
        return $this->client->request('GET', $page)->filter($selecteur)->form();
    }

    /** @param array<string, string> $serveur */
    private function soumettre(Form $f, array $change = [], array $serveur = []): void
    {
        $this->client->request($f->getMethod(), $f->getUri(), array_replace($f->getPhpValues(), $change), [], $serveur);
    }

    private function ecarterEnBase(): void
    {
        $offre = $this->em()->find(Offre::class, $this->offreId);
        $offre->setEcartee(true);
        $this->em()->flush();
    }

    private function estEcartee(): bool
    {
        return $this->em()->find(Offre::class, $this->offreId)->isEcartee();
    }

    /** Chemin et requête de la redirection, qu'elle soit absolue ou relative. */
    private function cheminRequeteRedirige(): string
    {
        $adresse = $this->redirection();

        return (string) parse_url($adresse, \PHP_URL_PATH).(null !== ($q = parse_url($adresse, \PHP_URL_QUERY)) ? '?'.$q : '');
    }

    public function testLaPageContientUneSeuleCarteDeLOffre(): void
    {
        $page = $this->client->request('GET', $this->adresse());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#offre-'.$this->offreId));
    }

    public function testUneOffreInconnueRepond404(): void
    {
        $this->client->request('GET', '/offres/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeChevronRevientALaRechercheDontOnVient(): void
    {
        $chevron = $this->client->request('GET', $this->adresse())->filter('a[data-retour]');

        self::assertSame('/offres?recherche='.$this->rechercheId, $chevron->attr('href'));
        self::assertSame('/offres?recherche='.$this->rechercheId, $chevron->attr('data-parent-chemin'));
        self::assertSame('Offres - '.$this->titreRecherche, $chevron->attr('data-parent-nom'));
        self::assertNull($chevron->attr('hidden'));
    }

    public function testSansRechercheLeChevronRevientAuxOffres(): void
    {
        $chevron = $this->client->request('GET', $this->adresse(false))->filter('a[data-retour]');

        self::assertSame('/offres', $chevron->attr('href'));
        self::assertSame('/offres', $chevron->attr('data-parent-chemin'));
        self::assertSame('Offres', $chevron->attr('data-parent-nom'));
        self::assertNull($chevron->attr('hidden'));
    }

    public function testUneRechercheInconnueRevientAuxOffres(): void
    {
        $chevron = $this->client->request('GET', '/offres/'.$this->offreId.'?recherche=999999')->filter('a[data-retour]');

        self::assertSame('/offres', $chevron->attr('href'));
        self::assertSame('/offres', $chevron->attr('data-parent-chemin'));
        self::assertSame('Offres', $chevron->attr('data-parent-nom'));
    }

    public function testLesFormulairesDeLaCartePortentDepuisOffreEtLaRecherche(): void
    {
        $page = $this->client->request('GET', $this->adresse());

        foreach (['form[action="/offres/'.$this->offreId.'/ecarter"]', '#favori-'.$this->offreId] as $selecteur) {
            self::assertSame('offre', $page->filter($selecteur)->filter('input[name="depuis"]')->attr('value'), $selecteur);
            self::assertSame((string) $this->rechercheId, $page->filter($selecteur)->filter('input[name="recherche"]')->attr('value'), $selecteur);
        }
    }

    public function testSansRechercheLesFormulairesNOntPasDeChampRecherche(): void
    {
        $page = $this->client->request('GET', $this->adresse(false));

        foreach (['form[action="/offres/'.$this->offreId.'/ecarter"]', '#favori-'.$this->offreId] as $selecteur) {
            self::assertSame('offre', $page->filter($selecteur)->filter('input[name="depuis"]')->attr('value'), $selecteur);
            self::assertCount(0, $page->filter($selecteur)->filter('input[name="recherche"]'), $selecteur);
        }
    }

    public function testEcarterDepuisLaPageRevientALaRecherche(): void
    {
        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/offres/'.$this->offreId.'/ecarter"]'));

        self::assertTrue($this->client->getResponse()->isRedirect());
        self::assertSame('/offres?recherche='.$this->rechercheId, $this->cheminRequeteRedirige());
        self::assertTrue($this->estEcartee());
    }

    public function testEcarterDepuisLaPageAvecTurboRedirigeAussi(): void
    {
        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/offres/'.$this->offreId.'/ecarter"]'), serveur: self::TURBO);

        self::assertTrue($this->client->getResponse()->isRedirect(), 'pas de turbo-stream : la page de l\'offre disparaît');
        self::assertSame('/offres?recherche='.$this->rechercheId, $this->cheminRequeteRedirige());
        self::assertTrue($this->estEcartee());
    }

    public function testEcarterSansRechercheRevientAuxOffres(): void
    {
        $this->soumettre($this->formulaire($this->adresse(false), 'form[action="/offres/'.$this->offreId.'/ecarter"]'), serveur: self::TURBO);

        self::assertSame('/offres', $this->cheminRequeteRedirige());
        self::assertTrue($this->estEcartee());
    }

    public function testEcarterAvecUnJetonRefuseRevientSurLOffreSansRienChanger(): void
    {
        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/offres/'.$this->offreId.'/ecarter"]'), ['_token' => 'faux']);

        self::assertSame($this->adresse(), $this->cheminRequeteRedirige());
        self::assertFalse($this->estEcartee());
    }

    public function testRetablirDepuisLaPageRevientSurLOffre(): void
    {
        $this->ecarterEnBase();

        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/offres/'.$this->offreId.'/retablir"]'));

        self::assertSame($this->adresse(), $this->cheminRequeteRedirige());
        self::assertFalse($this->estEcartee());
    }

    public function testRetablirAvecUnJetonRefuseRevientSurLOffreSansRienChanger(): void
    {
        $this->ecarterEnBase();

        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/offres/'.$this->offreId.'/retablir"]'), ['_token' => 'faux']);

        self::assertSame($this->adresse(), $this->cheminRequeteRedirige());
        self::assertTrue($this->estEcartee());
    }

    public function testEcarterDepuisLaListeAvecTurboResteUnTurboStream(): void
    {
        $page = $this->client->request('GET', '/offres');
        $formulaire = $page->filter('form[action="/offres/'.$this->offreId.'/ecarter"]');
        self::assertCount(0, $formulaire->filter('input[name="depuis"]'));

        $this->soumettre($formulaire->form(), serveur: self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<turbo-stream action="remove" target="offre-'.$this->offreId.'">', $this->contenu());
    }

    public function testLeFavoriDepuisLaPageRevientSurLOffre(): void
    {
        $this->soumettre($this->formulaire($this->adresse(), '#favori-'.$this->offreId));

        self::assertSame($this->adresse(), $this->cheminRequeteRedirige());
    }

    public function testLeCoeurReafficheParTurboGardeLaRecherche(): void
    {
        $this->soumettre($this->formulaire($this->adresse(), '#favori-'.$this->offreId), serveur: self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<turbo-stream action="replace" target="favori-'.$this->offreId.'">', $this->contenu());
        self::assertStringContainsString('<input type="hidden" name="depuis" value="offre">', $this->contenu());
        self::assertStringContainsString('<input type="hidden" name="recherche" value="'.$this->rechercheId.'">', $this->contenu());
    }

    public function testAjouterUneCompetenceRevientSurLOffreAvecSaRecherche(): void
    {
        $date = new \DateTimeImmutable('2026-12-27 09:00:00');
        $analyse = new AnalyseConcordance($this->em()->find(Offre::class, $this->offreId), $date);
        $analyse->remplacer(70, [], [], [['libelle' => 'Symfony', 'etat' => 'absente', 'couvertePar' => null]], 'profil', $date);
        $this->em()->persist($analyse);
        $this->em()->flush();

        $this->soumettre($this->formulaire($this->adresse(), 'form[action="/profil/competences"]'));

        self::assertSame($this->adresse(), $this->cheminRequeteRedirige());
    }
}
