<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Evenement\Evenement;
use App\Evenement\EvenementBrut;
use App\Evenement\ImporteurEvenements;
use App\Evenement\TypeEvenement;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\OffreSource;
use App\Tests\Support\BaseDeDonneesTestCase;

/**
 * Les textes d'une source ne dépassent jamais la colonne qui les reçoit. SQLite n'impose pas les longueurs :
 * on les vérifie avec les métadonnées de Doctrine, pour que PostgreSQL ne puisse pas refuser l'écriture.
 */
final class ChampsBornesTest extends BaseDeDonneesTestCase
{
    private const LONG = 5000;
    private const ENTIER_MAX = 2147483647;
    private const URL_MAX = 2000;

    private int $compteur = 0;

    private function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-24 10:00:00');
    }

    /** Un texte de $taille caractères avec un NUL et un octet UTF-8 invalide au milieu. */
    private static function sale(int $taille = self::LONG): string
    {
        $moitie = intdiv($taille, 2);

        return str_repeat('é', $moitie)."\0\xC3".str_repeat('x', $taille - $moitie);
    }

    private function offreSale(?string $id = null): OffreBrute
    {
        return new OffreBrute(
            source: 'adzuna',
            idExterne: $id ?? self::sale(),
            intitule: self::sale(),
            entreprise: self::sale(),
            lieu: self::sale(),
            remote: false,
            contrat: self::sale(),
            salaireTexte: self::sale(),
            salaireMin: 40000,
            salaireMax: 50000,
            url: 'https://exemple.test/offre',
            description: self::sale(),
            texteComplet: self::sale(),
            salaireDevise: 'EUR',
        );
    }

    private function evenementSale(): EvenementBrut
    {
        return new EvenementBrut('france_travail', self::sale(), self::sale(), TypeEvenement::Salon, $this->maintenant(), self::sale(), 'https://exemple.test/salon');
    }

    /**
     * Les colonnes de type string de l'entité dont la valeur dépasse la longueur déclarée, ou contient un NUL.
     *
     * @return list<string>
     */
    private function colonnesFautives(object $entite): array
    {
        $meta = $this->em->getClassMetadata($entite::class);
        $fautives = [];
        foreach ($meta->getFieldNames() as $champ) {
            $valeur = $meta->getFieldValue($entite, $champ);
            if ('string' !== $meta->getTypeOfField($champ) || !is_string($valeur)) {
                continue;
            }
            $mapping = $meta->getFieldMapping($champ);
            $longueur = is_array($mapping) ? ($mapping['length'] ?? null) : $mapping->length;
            if ((null !== $longueur && mb_strlen($valeur) > $longueur) || str_contains($valeur, "\0") || !mb_check_encoding($valeur, 'UTF-8')) {
                $fautives[] = $entite::class.'::'.$champ.' ('.mb_strlen($valeur).' pour '.($longueur ?? '∞').')';
            }
        }

        return $fautives;
    }

    public function testUneOffreAuxTextesDemesuresEntreDansSesColonnes(): void
    {
        $this->enregistreur()->enregistrer([$this->offreSale()], $this->maintenant());
        $this->em->clear();

        $offre = $this->offres()->findAll()[0];
        self::assertSame([], $this->colonnesFautives($offre));
        $lien = $offre->getLiens()[0];
        self::assertInstanceOf(OffreSource::class, $lien);
        self::assertSame([], $this->colonnesFautives($lien));
        self::assertLessThanOrEqual(200, mb_strlen($lien->getIdExterne()));
    }

    public function testUnEvenementAuxTextesDemesuresEntreDansSesColonnes(): void
    {
        (new ImporteurEvenements($this->em, $this->evenements()))->importer([$this->evenementSale()]);
        $this->em->clear();

        $evenement = $this->evenements()->findAll()[0];
        self::assertInstanceOf(Evenement::class, $evenement);
        self::assertSame([], $this->colonnesFautives($evenement));
    }

    public function testLeMemeIdentifiantTresLongRetrouveLaMemeOffreAuPassageSuivant(): void
    {
        $this->enregistreur()->enregistrer([$this->offreSale()], $this->maintenant());
        $this->em->clear();

        $nouvelles = $this->enregistreur()->enregistrer([$this->offreSale()], new \DateTimeImmutable('2026-12-24 14:00:00'));

        self::assertSame(0, $nouvelles);
        $offres = $this->offres()->findAll();
        self::assertCount(1, $offres);
        self::assertCount(1, $offres[0]->getLiens());
    }

    public function testLeMemeEvenementAIdentifiantTresLongNEstPasCreeDeuxFois(): void
    {
        $importeur = new ImporteurEvenements($this->em, $this->evenements());
        $importeur->importer([$this->evenementSale()]);
        $this->em->clear();

        $crees = $importeur->importer([$this->evenementSale()]);

        self::assertSame(0, $crees);
        self::assertCount(1, $this->evenements()->findAll());
    }

    public function testDeuxAnnoncesDuMemeLotAvecLaMemeSourceEtLeMemeIdentifiantDonnentUneSeuleOffre(): void
    {
        $lot = $this->enregistreur()->enregistrerLot([
            self::brute(id: '42', intitule: 'Développeur PHP'),
            self::brute(id: '42', intitule: 'Consultant Symfony'),
        ], $this->maintenant());

        self::assertCount(1, $lot->offres);
        self::assertCount(1, $this->offres()->findAll());
        self::assertCount(1, $this->offres()->findAll()[0]->getLiens());
    }

    public function testUneDeviseQuiNEstPasTroisLettresEstIgnoree(): void
    {
        foreach (['EURO', 'E', '€€€', '12$', ''] as $devise) {
            self::assertNull($this->offreAvecSalaire(40000, 50000, $devise)->getSalaireDevise(), 'devise « '.$devise.' »');
        }
    }

    public function testUneDeviseDeTroisLettresEstGardee(): void
    {
        self::assertSame('CAD', $this->offreAvecSalaire(40000, 50000, 'CAD')->getSalaireDevise());
    }

    public function testDesMontantsNegatifsOuAuDelaDUnEntierSontIgnores(): void
    {
        $offre = $this->offreAvecSalaire(-1, self::ENTIER_MAX + 1, 'EUR');

        self::assertNull($offre->getSalaireMin());
        self::assertNull($offre->getSalaireMax());
    }

    public function testLesMontantsAuxLimitesSontGardes(): void
    {
        $offre = $this->offreAvecSalaire(0, self::ENTIER_MAX, 'EUR');

        self::assertSame(0, $offre->getSalaireMin());
        self::assertSame(self::ENTIER_MAX, $offre->getSalaireMax());
    }

    public function testUneUrlDeLienDePlusDeDeuxMilleCaracteresEstIgnoree(): void
    {
        $this->enregistreur()->enregistrer([
            new OffreBrute('adzuna', '1', 'Développeur PHP', 'Acme', url: 'https://exemple.test/'.str_repeat('a', self::URL_MAX)),
            new OffreBrute('jobicy', '2', 'Développeur PHP', 'Acme', url: 'https://exemple.test/'.str_repeat('a', 100)),
        ], $this->maintenant());
        $this->em->clear();

        $urls = [];
        foreach ($this->offres()->findAll()[0]->getLiens() as $lien) {
            $urls[$lien->getSource()] = $lien->getUrl();
        }
        self::assertNull($urls['adzuna']);
        self::assertSame('https://exemple.test/'.str_repeat('a', 100), $urls['jobicy']);
    }

    public function testUneUrlDEvenementDePlusDeDeuxMilleCaracteresEstIgnoree(): void
    {
        $brut = new EvenementBrut('france_travail', '1', 'Salon', TypeEvenement::Salon, $this->maintenant(), 'Exempleville', 'https://exemple.test/'.str_repeat('a', self::URL_MAX));
        (new ImporteurEvenements($this->em, $this->evenements()))->importer([$brut]);
        $this->em->clear();

        self::assertNull($this->evenements()->findAll()[0]->getUrl());
    }

    private function offreAvecSalaire(?int $min, ?int $max, string $devise): Offre
    {
        $intitule = 'Développeur PHP '.++$this->compteur;
        $brute = new OffreBrute('adzuna', 'salaire-'.$this->compteur, $intitule, 'Acme', remote: true, salaireTexte: 'selon profil', salaireMin: $min, salaireMax: $max, salaireDevise: $devise);
        $this->enregistreur()->enregistrer([$brute], $this->maintenant());
        $this->em->clear();

        return $this->offres()->findOneBy(['intitule' => $intitule]);
    }
}
