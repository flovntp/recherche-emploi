<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Ia\ErreurFournisseur;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Profil\Profil;
use App\Tests\Support\NavigateurTestCase;
use App\Tests\Support\ReponsesConcordance;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/** Où l'on revient après le calcul de concordance, l'ajout d'une compétence ou le favori : le champ « depuis » de la carte (sans Turbo). */
final class RetourDepuisTest extends NavigateurTestCase
{
    private const INVENTEE = 'https://pirate.example';

    private Offre $offre;
    private Candidature $candidature;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre();
        $this->candidature = $this->candidature($this->offre);
        $this->offre->mettreEnFavori(new \DateTimeImmutable('2026-12-27 10:00:00'));
        $analyse = new AnalyseConcordance($this->offre, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $analyse->remplacer(70, [], [], [['libelle' => 'Symfony', 'etat' => 'absente', 'couvertePar' => null]], 'profil', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em()->persist($analyse);
        $this->em()->flush();
    }

    /** @return iterable<string, array{string}> */
    public static function origines(): iterable
    {
        yield 'depuis le suivi' => ['suivi'];
        yield 'depuis les favoris' => ['favoris'];
        yield 'une valeur inventée' => ['inventee'];
        yield 'sans « depuis » (liste des offres)' => ['absent'];
    }

    /** Le formulaire de la carte tel qu'il est sur la page d'origine ; « inventee » est celui du suivi, dont « depuis » est falsifié. */
    private function formulaire(string $origine, string $selecteur): Form
    {
        $page = match ($origine) {
            'suivi', 'inventee' => '/suivi/'.$this->candidature->getId(),
            'favoris' => '/favoris',
            default => '/offres',
        };
        $contenu = $this->client->request('GET', $page)->filter($selecteur);
        if (0 === $contenu->count()) {
            // La liste et les favoris chargent « Pourquoi ce score » à la demande : le formulaire est dans le panneau.
            $contenu = $this->panneau($origine)->filter($selecteur);
        }
        $formulaire = $contenu->form();
        if ('inventee' === $origine) {
            $formulaire['depuis']->setValue(self::INVENTEE);
        }

        return $formulaire;
    }

    /** Le panneau tel que le cadre de la liste (ou des favoris) le demande. */
    private function panneau(string $origine): Crawler
    {
        $id = (int) $this->offre->getId();
        $depuis = 'favoris' === $origine ? '?depuis=favoris' : '';

        return $this->client->request('GET', '/offres/'.$id.'/concordance'.$depuis, [], [], ['HTTP_TURBO_FRAME' => 'concordance-panneau-'.$id]);
    }

    /** @param array<string, string> $change @param array<string, string> $serveur */
    private function soumettre(Form $formulaire, array $change = [], array $serveur = []): void
    {
        $this->client->request($formulaire->getMethod(), $formulaire->getUri(), array_replace($formulaire->getPhpValues(), $change), [], $serveur);
    }

    private function assertRetour(string $origine): void
    {
        $id = (int) $this->offre->getId();
        $attendu = match ($origine) {
            'suivi' => '/suivi/'.$this->candidature->getId(),
            'favoris' => '/favoris#offre-'.$id,
            default => '/offres',
        };
        self::assertTrue($this->client->getResponse()->isRedirect(), 'une redirection est attendue');
        $adresse = $this->redirection();
        self::assertMatchesRegularExpression('~^'.preg_quote($attendu, '~').('favoris' === $origine ? '$' : '([#?]|$)').'~', $adresse);
        self::assertStringNotContainsString('pirate', $adresse);
    }

    private function contientDepuis(string $html, string $valeur): bool
    {
        return 1 === preg_match('~name="depuis"[^>]*value="'.$valeur.'"|value="'.$valeur.'"[^>]*name="depuis"~', $html);
    }

    #[DataProvider('origines')]
    public function testLeCalculDeConcordanceReussiRevientAOuIlEtait(string $origine): void
    {
        $this->reponsesIa([ReponsesConcordance::pour([$this->offre], 72)]);

        $this->soumettre($this->formulaire($origine, 'form[action="/offres/'.$this->offre->getId().'/concordance"]'));

        $this->assertRetour($origine);
    }

    #[DataProvider('origines')]
    public function testLeCalculDeConcordanceEnEchecRevientAOuIlEtait(string $origine): void
    {
        $this->reponsesIa([new ErreurFournisseur('Délai dépassé.')]);

        $this->soumettre($this->formulaire($origine, 'form[action="/offres/'.$this->offre->getId().'/concordance"]'));

        $this->assertRetour($origine);
    }

    #[DataProvider('origines')]
    public function testLeCalculDeConcordanceAvecUnJetonRefuseRevientAOuIlEtaitSansAppelerLIa(string $origine): void
    {
        $this->soumettre($this->formulaire($origine, 'form[action="/offres/'.$this->offre->getId().'/concordance"]'), ['_token' => 'faux']);

        $this->assertRetour($origine);
        self::assertSame([], $this->ia->prompts);
    }

    #[DataProvider('origines')]
    public function testAjouterUneCompetenceRevientAOuIlEtait(string $origine): void
    {
        $this->soumettre($this->formulaire($origine, 'form[action="/profil/competences"]'));

        $this->assertRetour($origine);
        self::assertContains('Symfony', $this->em()->getRepository(Profil::class)->findAll()[0]->getCompetences());
    }

    #[DataProvider('origines')]
    public function testAjouterUneCompetenceAvecUnJetonRefuseRevientAOuIlEtait(string $origine): void
    {
        $this->soumettre($this->formulaire($origine, 'form[action="/profil/competences"]'), ['_token' => 'faux']);

        $this->assertRetour($origine);
        self::assertNotContains('Symfony', $this->em()->getRepository(Profil::class)->findAll()[0]->getCompetences());
    }

    #[DataProvider('origines')]
    public function testLeFavoriRevientAOuIlEtait(string $origine): void
    {
        $this->soumettre($this->formulaire($origine, '#favori-'.$this->offre->getId()));

        $this->assertRetour($origine);
    }

    public function testLeFavoriAvecUnJetonRefuseRevientAOuIlEtait(): void
    {
        $this->soumettre($this->formulaire('suivi', '#favori-'.$this->offre->getId()), ['_token' => 'faux']);

        $this->assertRetour('suivi');
    }

    public function testDepuisSuiviSansCandidatureLieeRevientAuxOffres(): void
    {
        $autre = $this->offre('Architecte IA', 'Globex', '2', 'https://exemple.test/annonce/2');
        $this->reponsesIa([ReponsesConcordance::pour([$autre], 60)]);
        $formulaire = $this->client->request('GET', '/offres')->filter('form[action="/offres/'.$autre->getId().'/concordance"]')->form();

        $this->soumettre($formulaire, ['depuis' => 'suivi']);

        self::assertMatchesRegularExpression('~^/offres([#?]|$)~', $this->redirection());
    }

    public function testLaCarteDuSuiviPorteLeChampDepuisSuivi(): void
    {
        $page = $this->client->request('GET', '/suivi/'.$this->candidature->getId());

        foreach (['form[action="/offres/'.$this->offre->getId().'/concordance"]', '#favori-'.$this->offre->getId(), 'form[action="/profil/competences"]'] as $selecteur) {
            self::assertSame('suivi', $page->filter($selecteur)->filter('input[name="depuis"]')->attr('value'), $selecteur);
        }
    }

    public function testLaListeDesOffresNAPasDeChampDepuis(): void
    {
        $page = $this->client->request('GET', '/offres');

        self::assertCount(0, $page->filter('#offre-'.$this->offre->getId().' input[name="depuis"]'));
    }

    public function testLeCalculEnTurboStreamRedessineLeChampDepuis(): void
    {
        $this->reponsesIa([['offres' => [ReponsesConcordance::entree((int) $this->offre->getId(), 72, [['libelle' => 'Symfony', 'etat' => 'absente', 'couverte_par' => null]])]]]);

        $this->soumettre($this->formulaire('suivi', 'form[action="/offres/'.$this->offre->getId().'/concordance"]'), serveur: self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertTrue($this->contientDepuis($this->contenu(), 'suivi'));
    }

    public function testLeCalculEnTurboStreamSansDepuisNeRedessinePasLeChamp(): void
    {
        $this->reponsesIa([['offres' => [ReponsesConcordance::entree((int) $this->offre->getId(), 72, [['libelle' => 'Symfony', 'etat' => 'absente', 'couverte_par' => null]])]]]);

        $this->soumettre($this->formulaire('absent', 'form[action="/offres/'.$this->offre->getId().'/concordance"]'), serveur: self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('name="depuis"', $this->contenu());
    }

    public function testLeFavoriEnTurboStreamRedessineLeChampDepuis(): void
    {
        $this->soumettre($this->formulaire('suivi', '#favori-'.$this->offre->getId()), serveur: self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertTrue($this->contientDepuis($this->contenu(), 'suivi'));
    }
}
