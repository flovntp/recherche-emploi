<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Première cellule de la liste du suivi : entreprise, intitulé, puis contrat · temps · tarif. */
final class ListeSuiviTest extends NavigateurTestCase
{
    public function testLaPremiereCelluleReunitEntrepriseIntituleEtConditions(): void
    {
        $brute = new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', contrat: 'Freelance', salaireTexte: '510 €/jour', texteComplet: 'Mission à temps plein.');
        $offre = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-29 09:00:00'))->offres[0];
        $this->candidature($offre);

        $cellule = $this->client->request('GET', '/suivi')->filter('tbody td')->first();

        self::assertResponseIsSuccessful();
        self::assertSame('Acme', $cellule->filter('a.lien-ligne')->text());
        self::assertSame('Développeur PHP', $cellule->filter('.intitule-suivi')->text());
        self::assertSame('Freelance · Temps plein · 510 €/j', str_replace("\u{A0}", ' ', $cellule->filter('.conditions-suivi')->text()));
    }

    public function testSansConditionsConnuesLaLigneNEstPasAffichee(): void
    {
        $this->candidature(null);

        $page = $this->client->request('GET', '/suivi');

        self::assertCount(1, $page->filter('.intitule-suivi'));
        self::assertCount(0, $page->filter('.conditions-suivi'));
    }

    public function testLaColonneConcordanceSuitLeStatut(): void
    {
        $this->candidature(null);

        $entetes = $this->client->request('GET', '/suivi')->filter('thead th')->each(fn (Crawler $th): string => $this->normaliser($th->text()));

        $position = array_search('Statut', $entetes, true);
        self::assertNotFalse($position);
        self::assertSame('Concordance', $entetes[$position + 1] ?? null);
    }

    public function testUneOffreAnalyseeAfficheSonScoreEnBadgeForte(): void
    {
        $offre = $this->offre();
        $this->analyser($offre, 82);
        $this->candidature($offre);

        $cellule = $this->celluleConcordance($this->client->request('GET', '/suivi'))->first();

        self::assertCount(1, $cellule->filter('span.badge.concord.forte'));
        self::assertSame('82 %', $this->normaliser($cellule->filter('span.badge.concord')->text()));
    }

    public function testUneOffreSansAnalyseAfficheACalculer(): void
    {
        $this->candidature($this->offre());

        $page = $this->client->request('GET', '/suivi');

        self::assertSame('À calculer', $this->normaliser($this->celluleConcordance($page)->first()->text()));
        self::assertCount(0, $page->filter('.badge.concord'));
    }

    public function testUneCandidatureSansOffreAfficheUnTiret(): void
    {
        $this->candidature(null);

        $page = $this->client->request('GET', '/suivi');

        self::assertSame('—', $this->normaliser($this->celluleConcordance($page)->first()->text()));
    }

    public function testChaqueLigneAfficheLeScoreDeSonOffre(): void
    {
        $premiere = $this->offre('Développeur PHP', 'Acme', '1');
        $seconde = $this->offre('Lead PHP', 'Globex', '2');
        $this->analyser($premiere, 82);
        $this->analyser($seconde, 35);
        $this->candidature($premiere, entreprise: 'Acme');
        $this->candidature($seconde, entreprise: 'Globex', intitule: 'Lead PHP');

        $scores = [];
        $this->client->request('GET', '/suivi')->filter('tbody tr')->each(function (Crawler $ligne) use (&$scores): void {
            $scores[$this->normaliser($ligne->filter('.lien-ligne')->text())] = $this->normaliser($this->celluleConcordance($ligne)->text());
        });

        ksort($scores);
        self::assertSame(['Acme' => '82 %', 'Globex' => '35 %'], $scores);
    }

    private function analyser(Offre $offre, int $score): void
    {
        $date = new \DateTimeImmutable('2026-12-29 09:00:00');
        $analyse = new AnalyseConcordance($offre, $date);
        $analyse->remplacer($score, [], [], [], 'profil', $date);
        $this->em()->persist($analyse);
        $this->em()->flush();
    }

    private function celluleConcordance(Crawler $page): Crawler
    {
        return $page->filter('td[data-label="Concordance"]');
    }

    private function normaliser(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', $texte)));
    }
}
