<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\FiltreOffres;
use App\Offre\MarqueurExpiration;
use App\Offre\Offre;
use App\Tests\Support\BaseDeDonneesTestCase;

final class ExpirationTest extends BaseDeDonneesTestCase
{
    private const ABSENCES_MAX = 2;

    private function heure(int $heures): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('2026-12-24 06:00:00'))->modify('+'.$heures.' hours');
    }

    /** Une exécution complète : enregistre les offres vues, puis marque les absentes. */
    private function executer(int $heures, array $brutes, array $sourcesFiables = ['adzuna']): int
    {
        $debut = $this->heure($heures);
        $this->enregistreur()->enregistrer($brutes, $debut);

        return (new MarqueurExpiration($this->em, self::ABSENCES_MAX))->marquer($debut, $sourcesFiables);
    }

    private function offre(): Offre
    {
        return $this->offres()->findAll()[0];
    }

    public function testExpireApresNExecutionsSansLaVoir(): void
    {
        $this->executer(0, [self::brute(id: '1'), self::brute(id: '2', intitule: 'Autre poste')]);
        $this->executer(6, [self::brute(id: '2', intitule: 'Autre poste')]);
        self::assertFalse($this->offre()->isExpiree(), 'une seule absence ne suffit pas');

        $expirees = $this->executer(12, [self::brute(id: '2', intitule: 'Autre poste')]);

        self::assertSame(1, $expirees);
        self::assertTrue($this->offre()->isExpiree());
        self::assertFalse($this->offres()->findAll()[1]->isExpiree());
    }

    public function testUneOffreRevueCesseDetreExpiree(): void
    {
        $this->executer(0, [self::brute(id: '1'), self::brute(id: '2', intitule: 'Autre poste')]);
        $this->executer(6, [self::brute(id: '2', intitule: 'Autre poste')]);
        $this->executer(12, [self::brute(id: '2', intitule: 'Autre poste')]);
        self::assertTrue($this->offre()->isExpiree());

        $this->executer(18, [self::brute(id: '1'), self::brute(id: '2', intitule: 'Autre poste')]);

        self::assertFalse($this->offre()->isExpiree());
        self::assertSame(0, $this->offre()->getLiens()->first()->getAbsences());
    }

    public function testUneSourceNonFiableNeFaitRienExpirer(): void
    {
        $this->executer(0, [self::brute(id: '1')]);
        $this->executer(6, [], []);
        $this->executer(12, [], []);

        self::assertFalse($this->offre()->isExpiree());
    }

    public function testUneSourceTronqueeNeFaitPasAvancerLeCompteurDAbsences(): void
    {
        $this->executer(0, [self::brute(id: '1')]);
        // Source tronquée : LanceurVeille la retire des sources fiables.
        $this->executer(6, [], []);
        self::assertSame(0, $this->offre()->getLiens()->first()->getAbsences());

        // Résultats complets : l'absence est comptée.
        $this->executer(12, []);
        self::assertSame(1, $this->offre()->getLiens()->first()->getAbsences());
    }

    public function testNExpirePasTantQuUneSourceLaRenvoie(): void
    {
        $this->executer(0, [self::brute('adzuna', 'A1', 'Développeur PHP', 'Acme', null, true), self::brute('france_travail', 'F1', 'Développeur PHP', 'Acme', null, true)], ['adzuna', 'france_travail']);
        $this->executer(6, [self::brute('france_travail', 'F1', 'Développeur PHP', 'Acme', null, true)], ['adzuna', 'france_travail']);
        $this->executer(12, [self::brute('france_travail', 'F1', 'Développeur PHP', 'Acme', null, true)], ['adzuna', 'france_travail']);

        self::assertFalse($this->offre()->isExpiree());
    }

    public function testDateDExpirationDepassee(): void
    {
        $this->executer(0, [self::brute(expireLe: $this->heure(5))]);
        self::assertFalse($this->offre()->isExpiree());

        $expirees = $this->executer(6, []);

        self::assertSame(1, $expirees, 'la date d\'expiration suffit, sans attendre les absences');
        self::assertTrue($this->offre()->isExpiree());
    }

    public function testFiltreMasqueLesExpireesEtLesEcartees(): void
    {
        $this->enregistreur()->enregistrer([self::brute(id: '1'), self::brute(id: '2', intitule: 'Écartée'), self::brute(id: '3', intitule: 'Expirée')], $this->heure(0));
        foreach ($this->offres()->findAll() as $offre) {
            'Écartée' === $offre->getIntitule() && $offre->setEcartee(true);
            'Expirée' === $offre->getIntitule() && $offre->setExpiree(true);
        }
        $this->em->flush();

        $filtre = new FiltreOffres();
        self::assertCount(1, $this->offres()->rechercher($filtre, null));
        $filtre->masquerExpirees = false;
        self::assertCount(2, $this->offres()->rechercher($filtre, null));
        $filtre->ecartees = true;
        self::assertSame(['Écartée'], array_map(static fn (Offre $o): string => $o->getIntitule(), $this->offres()->rechercher($filtre, null)));
    }
}
