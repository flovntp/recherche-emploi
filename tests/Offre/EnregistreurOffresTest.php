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

    public function testLaMemeAnnonceDeCinqSourcesDonneUneSeuleOffre(): void
    {
        $brutes = array_map(
            static fn (string $source): OffreBrute => new OffreBrute(source: $source, idExterne: 'id-'.$source, intitule: 'Développeur PHP (H/F)', entreprise: 'Acme', remote: true, url: 'https://exemple.test/'.$source),
            ['adzuna', 'himalayas', 'jobicy', 'remotive', 'ia'],
        );

        $lot = $this->enregistreur()->enregistrerLot($brutes, $this->maintenant());

        self::assertSame(1, $lot->creees);
        self::assertCount(1, $lot->offres);
        self::assertCount(5, $this->offres()->findAll()[0]->getLiens(), 'un lien par source');
    }

    public function testLaMemeCommuneEcriteDifferemmentDonneLaMemeEmpreinte(): void
    {
        self::assertSame(
            Empreinte::calculer('Acme', 'Développeur PHP', 'Lyon, Rhône', false),
            Empreinte::calculer('Acme', 'Développeur PHP', 'Lyon (69)', false),
            'Adzuna écrit « commune, département », les autres sources « commune (département) »',
        );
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

    public function testUneOffreConnueRecoitSonTexteCompletAuPassageSuivant(): void
    {
        $this->enregistreur()->enregistrer([self::brute('jobicy')], $this->maintenant());
        $this->em->clear();
        $brute = new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, texteComplet: str_repeat('é', 9000));

        $this->enregistreur()->enregistrer([$brute], $this->maintenant('2026-12-24 12:00:00'));

        $this->em->clear();
        self::assertSame(Offre::TEXTE_COMPLET_MAX, mb_strlen((string) $this->offres()->findAll()[0]->getTexteComplet()));
    }

    private static function payee(string $source, ?int $montant, ?string $devise = 'USD'): OffreBrute
    {
        $texte = null === $montant ? null : $montant.' '.$devise;

        return new OffreBrute($source, 'id-'.$source, 'Développeur PHP', 'Acme', remote: true, salaireTexte: $texte, salaireMin: $montant, salaireMax: $montant, salaireDevise: null === $montant ? null : $devise);
    }

    /**
     * @param list<OffreBrute> $brutes
     *
     * @return array{?string, ?int, ?int, ?string} le salaire enregistré après ce passage
     */
    private function salaireApres(array $brutes): array
    {
        $this->enregistreur()->enregistrer($brutes, $this->maintenant());
        $this->em->clear();
        $offre = $this->offres()->findAll()[0];

        return [$offre->getSalaireTexte(), $offre->getSalaireMin(), $offre->getSalaireMax(), $offre->getSalaireDevise()];
    }

    public function testLaMemeSourceMetAJourToutLeSalaire(): void
    {
        $this->salaireApres([self::payee('jobicy', 35, null)]);

        self::assertSame(['63700 USD', 63700, 63700, 'USD'], $this->salaireApres([self::payee('jobicy', 63700)]));
        self::assertSame(['63700 USD', 63700, 63700, 'USD'], $this->salaireApres([self::payee('jobicy', null)]), 'un salaire absent n\'efface rien');
    }

    public function testUneAutreSourceNeRemplaceJamaisUnSalaireConnu(): void
    {
        $this->salaireApres([self::payee('jobicy', 50000)]);
        $attendu = ['50000 USD', 50000, 50000, 'USD'];

        self::assertSame($attendu, $this->salaireApres([self::payee('himalayas', 70000, 'CAD')]));
        self::assertSame($attendu, $this->salaireApres([self::payee('himalayas', 70000, 'CAD'), self::payee('jobicy', 50000)]));
    }

    public function testLeSalaireResteALaSourceQuiLADonne(): void
    {
        $this->salaireApres([self::payee('jobicy', null), self::payee('himalayas', 70000, 'CAD')]);

        self::assertSame(['70000 CAD', 70000, 70000, 'CAD'], $this->salaireApres([self::payee('jobicy', 50000)]));
        self::assertSame(['80000 CAD', 80000, 80000, 'CAD'], $this->salaireApres([self::payee('himalayas', 80000, 'CAD')]));
    }

    public function testDeuxIntitulesRenvoientLaMemeOffreDansUnLot(): void
    {
        $nouvelles = $this->enregistreur()->enregistrer([self::brute(), self::brute()], $this->maintenant());

        self::assertSame(1, $nouvelles);
        self::assertCount(1, $this->offres()->findAll()[0]->getLiens());
    }
}
