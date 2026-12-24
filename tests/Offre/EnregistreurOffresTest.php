<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Empreinte;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\BaseDeDonneesTestCase;

final class EnregistreurOffresTest extends BaseDeDonneesTestCase
{
    private function maintenant(string $date = '2026-12-24 10:00:00'): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    public function testEmpreinteIgnoreAccentsCasseEtMentionHF(): void
    {
        $a = Empreinte::calculer('Acme', 'Développeur PHP Senior (H/F)', 'Exempleville (75)', false);
        $b = Empreinte::calculer('ACME', 'DEVELOPPEUR  php senior', '75 - EXEMPLEVILLE', false);
        $autre = Empreinte::calculer('Globex', 'Développeur PHP Senior', 'Exempleville', false);

        self::assertSame($a, $b);
        self::assertNotSame($a, $autre);
        self::assertSame(Empreinte::calculer('Acme', 'PHP', 'Paris', true), Empreinte::calculer('Acme', 'PHP', 'Lyon', true), 'en remote la ville ne compte pas');
    }

    public function testCreeLesOffresEtCompteLesNouvelles(): void
    {
        $nouvelles = $this->enregistreur()->enregistrer([
            self::brute(id: '1'),
            self::brute(id: '2', intitule: 'Consultant Symfony', entreprise: 'Globex'),
        ], $this->maintenant());

        self::assertSame(2, $nouvelles);
        self::assertCount(2, $this->offres()->findAll());
    }

    public function testRelanceNeCreeRien(): void
    {
        $this->enregistreur()->enregistrer([self::brute()], $this->maintenant());
        $nouvelles = $this->enregistreur()->enregistrer([self::brute()], $this->maintenant('2026-12-24 14:00:00'));

        self::assertSame(0, $nouvelles);
        $offre = $this->offres()->findAll()[0];
        self::assertSame('2026-12-24 10:00', $offre->getPremiereVue()->format('Y-m-d H:i'));
        self::assertSame('2026-12-24 14:00', $offre->getDerniereVue()->format('Y-m-d H:i'));
    }

    public function testFusionneLesDoublonsEntreSourcesEtGardeLesDeuxLiens(): void
    {
        $adzuna = self::brute('adzuna', 'A1', 'Développeur PHP Senior (H/F)', 'Acme', 'Exempleville (75)', false);
        $ft = new OffreBrute('france_travail', 'F1', 'Développeur PHP Senior', 'ACME', '75 - Exempleville', false, 'CDI', null, 'Annuel 52 k€', 52000, 60000, 'https://exemple.test/ft/F1');

        $nouvelles = $this->enregistreur()->enregistrer([$adzuna, $ft], $this->maintenant());

        self::assertSame(1, $nouvelles, 'le doublon ne compte pas comme nouvelle offre');
        $offres = $this->offres()->findAll();
        self::assertCount(1, $offres);
        self::assertCount(2, $offres[0]->getLiens());
        self::assertSame('CDI', $offres[0]->getContrat(), 'les champs vides sont complétés par l\'autre source');
        self::assertSame(52000, $offres[0]->getSalaireMin());
        self::assertSame('Annuel 52 k€', $offres[0]->getSalaireTexte());
        self::assertSame(['adzuna', 'france_travail'], array_map(static fn ($l): string => $l->getSource(), $offres[0]->getLiens()->toArray()));
    }

    public function testFusionEntreDeuxExecutions(): void
    {
        $this->enregistreur()->enregistrer([self::brute('adzuna', 'A1', 'Développeur PHP', 'Acme', 'Exempleville', false)], $this->maintenant());
        $this->em->clear();
        $nouvelles = $this->enregistreur()->enregistrer([self::brute('france_travail', 'F1', 'DÉVELOPPEUR PHP', 'acme', '75 Exempleville', false)], $this->maintenant('2026-12-24 12:00:00'));

        self::assertSame(0, $nouvelles);
        $offre = $this->offres()->findAll()[0];
        self::assertCount(2, $offre->getLiens());
        self::assertNotNull($this->offres()->trouverParLien('france_travail', 'F1'));
    }

    public function testDescriptionCourte(): void
    {
        $longue = new OffreBrute('adzuna', '9', 'PHP', 'Acme', null, true, description: str_repeat('é', 2000));
        $this->enregistreur()->enregistrer([$longue], $this->maintenant());

        $offre = $this->offres()->findAll()[0];
        self::assertInstanceOf(Offre::class, $offre);
        self::assertSame(Offre::DESCRIPTION_MAX, mb_strlen((string) $offre->getDescription()));
    }

    public function testDeuxIntitulesRenvoientLaMemeOffreDansUnLot(): void
    {
        $nouvelles = $this->enregistreur()->enregistrer([self::brute(), self::brute()], $this->maintenant());

        self::assertSame(1, $nouvelles);
        self::assertCount(1, $this->offres()->findAll()[0]->getLiens());
    }
}
