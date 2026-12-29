<?php

declare(strict_types=1);

namespace App\Offre;

use Doctrine\ORM\EntityManagerInterface;

/** Enregistre les offres renvoyées par les sources : fusionne les doublons (même empreinte), garde un lien par source. */
class EnregistreurOffres
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OffreRepository $offres,
    ) {
    }

    /**
     * @param list<OffreBrute> $brutes
     *
     * @return int le nombre d'offres jamais vues auparavant (les fusions et mises à jour ne comptent pas)
     */
    public function enregistrer(array $brutes, \DateTimeImmutable $vueLe): int
    {
        return $this->enregistrerLot($brutes, $vueLe)->creees;
    }

    /**
     * Comme enregistrer(), mais rend aussi les offres touchées : l'appelant décide lesquelles sont nouvelles
     * pour sa recherche (voir SuiviNouveautes). Deux sources qui donnent la même annonce (même empreinte) donnent une seule offre.
     *
     * @param list<OffreBrute> $brutes
     */
    public function enregistrerLot(array $brutes, \DateTimeImmutable $vueLe): LotEnregistre
    {
        /** @var array<string, Offre> $crees offres créées pendant ce lot, pas encore en base */
        $crees = [];
        /** @var array<string, Offre> $touchees offres distinctes du lot, par empreinte */
        $touchees = [];
        /** @var array<string, Offre> $parLien offres du lot par « source|idExterne » : la base ne voit pas encore leurs liens */
        $parLien = [];
        foreach ($brutes as $brute) {
            $empreinte = Empreinte::calculer($brute->entreprise, $brute->intitule, $brute->lieu, $brute->remote);
            $lien = $brute->source.'|'.$brute->idExterne;
            $offre = $parLien[$lien]
                ?? $this->offres->trouverParLien($brute->source, $brute->idExterne)
                ?? $crees[$empreinte] ?? $this->offres->trouverParEmpreinte($empreinte);
            if (null === $offre) {
                $offre = $crees[$empreinte] = $this->creer($brute, $empreinte, $vueLe);
            }
            $parLien[$lien] = $offre;
            $touchees[$offre->getEmpreinte()] = $offre;
            $this->rattacher($offre, $brute, $vueLe);
        }
        $this->em->flush();

        return new LotEnregistre(array_values($touchees), count($crees));
    }

    private function creer(OffreBrute $brute, string $empreinte, \DateTimeImmutable $vueLe): Offre
    {
        $offre = new Offre($empreinte, $brute->intitule, $vueLe);
        $this->em->persist($offre);

        return $offre;
    }

    private function rattacher(Offre $offre, OffreBrute $brute, \DateTimeImmutable $vueLe): void
    {
        $offre->completerAvec($brute);
        $offre->marquerVue($vueLe);
        $lien = $offre->trouverLien($brute->source, $brute->idExterne);
        if (null === $lien) {
            $offre->ajouterLien(new OffreSource($offre, $brute->source, $brute->idExterne, $brute->url, $vueLe));

            return;
        }
        $lien->marquerVue($vueLe, $brute->url);
    }
}
