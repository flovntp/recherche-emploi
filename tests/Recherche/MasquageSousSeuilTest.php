<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Recherche\FiltresRecherche;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\ConvertisseurFixe;

/** « Masquer les offres sous ce seuil » : une offre sans score calculé n'est jamais masquée. */
final class MasquageSousSeuilTest extends BaseDeDonneesTestCase
{
    private function noter(Offre $offre, int $score): void
    {
        $analyse = new AnalyseConcordance($offre, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $analyse->remplacer($score, [], [], [], 'profil', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em->persist($analyse);
    }

    public function testLesOffresSousLeSeuilDisparaissentMaisPasCellesSansScore(): void
    {
        [$bonne, $limite, $faible, $inconnue] = $this->offresEnregistrees(4);
        $this->noter($bonne, 80);
        $this->noter($limite, 60);
        $this->noter($faible, 40);
        $this->em->flush();
        $offres = [$bonne, $limite, $faible, $inconnue];

        $gardees = (new FiltresRecherche(new ConvertisseurFixe()))->sansSousLeSeuil($offres, $this->analyses()->parOffres($offres), 60);

        self::assertSame([$bonne, $limite, $inconnue], $gardees, 'seule la notée 40 est masquée (60 = seuil, gardée)');
    }

    public function testSansSeuilToutResteAffiche(): void
    {
        [$faible] = $this->offresEnregistrees(1);
        $this->noter($faible, 5);
        $this->em->flush();

        self::assertSame([$faible], (new FiltresRecherche(new ConvertisseurFixe()))->sansSousLeSeuil([$faible], $this->analyses()->parOffres([$faible]), null));
    }

    public function testParOffresNeFaitQueDesOffresDemandees(): void
    {
        [$a, $b] = $this->offresEnregistrees(2);
        $this->noter($a, 70);
        $this->noter($b, 30);
        $this->em->flush();

        $analyses = $this->analyses()->parOffres([$a]);

        self::assertSame([(int) $a->getId()], array_keys($analyses));
    }
}
