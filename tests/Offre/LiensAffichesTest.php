<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Offre;
use App\Offre\OffreSource;
use PHPUnit\Framework\TestCase;

/** Un seul bouton par source : le lien vu le plus récemment, les autres restent dans getLiens(). */
final class LiensAffichesTest extends TestCase
{
    private function offre(): Offre
    {
        return new Offre('empreinte', 'Développeur PHP', new \DateTimeImmutable('2026-12-01'));
    }

    private function lier(Offre $offre, string $source, string $id, ?string $url, string $vue): OffreSource
    {
        $lien = new OffreSource($offre, $source, $id, $url, new \DateTimeImmutable($vue));
        $offre->ajouterLien($lien);

        return $lien;
    }

    public function testLePlusRecentDUneSourceQuelQueSoitLOrdreDAjout(): void
    {
        $offre = $this->offre();
        $this->lier($offre, 'ia', '2', 'https://www.exemple.test/a', '2026-12-05');
        $recent = $this->lier($offre, 'ia', '1', 'https://exemple.test/a', '2026-12-10');
        self::assertSame([$recent], $offre->liensAffiches());

        $autre = $this->offre();
        $recent = $this->lier($autre, 'ia', '1', 'https://exemple.test/a', '2026-12-10');
        $this->lier($autre, 'ia', '2', 'https://www.exemple.test/a', '2026-12-05');
        self::assertSame([$recent], $autre->liensAffiches());
    }

    public function testEgaliteDeDateGardeLePremier(): void
    {
        $offre = $this->offre();
        $premier = $this->lier($offre, 'ia', '1', 'https://exemple.test/a', '2026-12-10');
        $this->lier($offre, 'ia', '2', 'https://www.exemple.test/a', '2026-12-10');

        self::assertSame([$premier], $offre->liensAffiches());
    }

    public function testDeuxSourcesUnLienChacuneDansLOrdre(): void
    {
        $offre = $this->offre();
        $this->lier($offre, 'ia', '1', 'https://exemple.test/a', '2026-12-05');
        $adzuna = $this->lier($offre, 'adzuna', '9', 'https://exemple.test/b', '2026-12-06');
        $iaRecent = $this->lier($offre, 'ia', '2', 'https://www.exemple.test/a', '2026-12-10');

        self::assertSame([$iaRecent, $adzuna], $offre->liensAffiches());
    }

    public function testUnLienSansAdresseEstIgnoreMemeLePlusRecent(): void
    {
        $offre = $this->offre();
        $avec = $this->lier($offre, 'ia', '1', 'https://exemple.test/a', '2026-12-05');
        $this->lier($offre, 'ia', '2', null, '2026-12-10');
        $this->lier($offre, 'adzuna', '3', '', '2026-12-11');

        self::assertSame([$avec], $offre->liensAffiches());
    }

    public function testGetLiensGardeTousLesLiens(): void
    {
        $offre = $this->offre();
        $this->lier($offre, 'ia', '1', 'https://exemple.test/a', '2026-12-10');
        $this->lier($offre, 'ia', '2', 'https://www.exemple.test/a', '2026-12-05');
        $this->lier($offre, 'ia', '3', null, '2026-12-11');

        self::assertCount(3, $offre->getLiens());
    }
}
