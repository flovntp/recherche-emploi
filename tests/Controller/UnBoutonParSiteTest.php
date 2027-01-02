<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Offre;
use App\Offre\OffreSource;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** La page d'une offre n'affiche qu'un bouton « Voir l'annonce » par source, celui du lien vu le plus récemment. */
final class UnBoutonParSiteTest extends NavigateurTestCase
{
    private const IA = 'Recherche par l\'IA';

    private int $offreId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offreId = (int) $this->offre()->getId();
    }

    private function lier(string $source, string $id, string $url, string $vue): void
    {
        $offre = $this->em()->find(Offre::class, $this->offreId);
        $lien = new OffreSource($offre, $source, $id, $url, new \DateTimeImmutable($vue));
        $this->em()->persist($lien);
        $offre->ajouterLien($lien);
        $this->em()->flush();
    }

    private function boutons(string $libelle): Crawler
    {
        $page = $this->client->request('GET', '/offres/'.$this->offreId);
        self::assertResponseIsSuccessful();

        return $page->filter('a.bouton.secondaire')->reduce(
            static fn (Crawler $a): bool => str_contains($a->text(), $libelle),
        );
    }

    public function testDeuxLiensDeLaMemeSourceDonnentUnSeulBouton(): void
    {
        $this->lier('ia', 'a', 'https://exemple.test/a', '2026-12-20 10:00:00');
        $this->lier('ia', 'b', 'https://www.exemple.test/a', '2026-12-25 10:00:00');

        $boutons = $this->boutons(self::IA);

        self::assertCount(1, $boutons);
        self::assertSame('https://www.exemple.test/a', $boutons->attr('href'));
    }

    public function testUneAutreSourceGardeSonBouton(): void
    {
        $this->lier('ia', 'a', 'https://exemple.test/a', '2026-12-25 10:00:00');
        $this->lier('ia', 'b', 'https://www.exemple.test/a', '2026-12-20 10:00:00');
        $this->lier('adzuna', 'c', 'https://exemple.test/c', '2026-12-21 10:00:00');

        $ia = $this->boutons(self::IA);
        self::assertCount(1, $ia);
        self::assertSame('https://exemple.test/a', $ia->attr('href'));
        self::assertCount(1, $this->boutons('Adzuna'));
    }
}
