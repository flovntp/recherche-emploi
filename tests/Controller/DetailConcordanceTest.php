<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use App\Tests\Support\ReponsesConcordance;

/** Le détail de concordance est ouvert sur la page d'une candidature, replié dans la recherche et les favoris. */
final class DetailConcordanceTest extends NavigateurTestCase
{
    private const DETAIL = 'details.detail-concordance';

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    private function analyser(Offre $offre): void
    {
        $analyse = new AnalyseConcordance($offre, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $analyse->remplacer(70, [], [], [['libelle' => 'Symfony', 'etat' => 'absente', 'couvertePar' => null]], 'profil', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em()->persist($analyse);
        $this->em()->flush();
    }

    public function testLeDetailEstOuvertSurLaPageDUneCandidature(): void
    {
        $offre = $this->offre();
        $candidature = $this->candidature($offre);
        $this->analyser($offre);

        $page = $this->client->request('GET', '/suivi/'.$candidature->getId());

        self::assertCount(1, $page->filter(self::DETAIL.'[open]'));
        self::assertCount(1, $page->filter(self::DETAIL.'[open] form[action="/profil/competences"]'));
    }

    public function testLeDetailResteReplieDansLaRechercheEtLesFavoris(): void
    {
        $offre = $this->offre();
        $offre->mettreEnFavori(new \DateTimeImmutable('2026-12-27 10:00:00'));
        $this->analyser($offre);

        foreach (['/offres', '/favoris'] as $adresse) {
            $page = $this->client->request('GET', $adresse);

            self::assertCount(1, $page->filter(self::DETAIL), $adresse);
            self::assertCount(0, $page->filter(self::DETAIL.'[open]'), $adresse);
        }
    }

    public function testLePremierCalculDepuisLeSuiviOuvreLeDetail(): void
    {
        $offre = $this->offre();
        $candidature = $this->candidature($offre);
        $this->reponsesIa([['offres' => [ReponsesConcordance::entree((int) $offre->getId(), 72, [['libelle' => 'Symfony', 'etat' => 'absente', 'couverte_par' => null]])]]]);
        $formulaire = $this->client->request('GET', '/suivi/'.$candidature->getId())->filter('form[action="/offres/'.$offre->getId().'/concordance"]')->form();

        $this->client->request($formulaire->getMethod(), $formulaire->getUri(), $formulaire->getPhpValues(), [], self::TURBO);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<details class="detail-concordance" open>', $this->contenu());
    }
}
