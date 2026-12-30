<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Offre;
use App\Offre\OffreSource;
use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\ORM\PersistentCollection;

/** OffreRepository::chargerLiens remplit les liens de plusieurs offres déjà chargées, sans les lire une offre à la fois. */
final class ChargerLiensTest extends BaseDeDonneesTestCase
{
    private const VUE = '2026-12-27 09:00:00';

    /**
     * Trois offres : trois liens (le premier vient de l'enregistrement), deux liens, aucun lien.
     *
     * @return list<int> leurs identifiants
     */
    private function offresAvecLiens(): array
    {
        [$a, $b, $c] = $this->offresEnregistrees(3);
        $vue = new \DateTimeImmutable(self::VUE);
        $a->ajouterLien(new OffreSource($a, 'jobicy', 'a-2', 'https://exemple.test/jobicy/a-2', $vue));
        $a->ajouterLien(new OffreSource($a, 'remotive', 'a-3', 'https://exemple.test/remotive/a-3', $vue));
        $b->ajouterLien(new OffreSource($b, 'jobicy', 'b-2', 'https://exemple.test/jobicy/b-2', $vue));
        $c->getLiens()->clear();
        $this->em->flush();

        return [(int) $a->getId(), (int) $b->getId(), (int) $c->getId()];
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Offre>
     */
    private function relire(array $ids): array
    {
        $this->em->clear();

        return array_map(fn (int $id): Offre => $this->em->find(Offre::class, $id), $ids);
    }

    private static function initialisee(Offre $offre): bool
    {
        $liens = $offre->getLiens();

        return $liens instanceof PersistentCollection && $liens->isInitialized();
    }

    /** @return list<string> */
    private static function identifiants(Offre $offre): array
    {
        return array_map(static fn (OffreSource $lien): string => $lien->getIdExterne(), $offre->getLiens()->toArray());
    }

    public function testApresRelectureLesLiensNeSontPasEncoreCharges(): void
    {
        $offres = $this->relire($this->offresAvecLiens());

        foreach ($offres as $offre) {
            self::assertFalse(self::initialisee($offre), 'offre '.$offre->getId());
        }
    }

    public function testToutesLesCollectionsSontInitialiseesOffreSansLienComprise(): void
    {
        $offres = $this->relire($this->offresAvecLiens());

        $this->offres()->chargerLiens($offres);

        foreach ($offres as $offre) {
            self::assertTrue(self::initialisee($offre), 'offre '.$offre->getId());
        }
    }

    public function testChaqueOffreAGardeSesLiensDansLOrdreDesIdentifiants(): void
    {
        $offres = $this->relire($this->offresAvecLiens());

        $this->offres()->chargerLiens($offres);

        [$a, $b, $c] = $offres;
        self::assertSame(['1', 'a-2', 'a-3'], self::identifiants($a));
        self::assertSame(['2', 'b-2'], self::identifiants($b));
        self::assertSame([], self::identifiants($c));
    }

    public function testUneListeVideNeDonneAucuneErreur(): void
    {
        $this->offres()->chargerLiens([]);

        $this->expectNotToPerformAssertions();
    }
}
