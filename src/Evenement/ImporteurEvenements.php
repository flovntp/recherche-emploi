<?php

declare(strict_types=1);

namespace App\Evenement;

use Doctrine\ORM\EntityManagerInterface;

/** Enregistre les événements renvoyés par la source : crée les nouveaux, met à jour les connus (le suivi est conservé). */
class ImporteurEvenements
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EvenementRepository $evenements,
    ) {
    }

    /**
     * @param list<EvenementBrut> $bruts
     *
     * @return int le nombre d'événements créés
     */
    public function importer(array $bruts): int
    {
        $crees = 0;
        $vus = [];
        foreach ($bruts as $brut) {
            $cle = $brut->source.'|'.$brut->idExterne;
            $evenement = $vus[$cle] ?? $this->evenements->trouverParExterne($brut->source, $brut->idExterne);
            if (null === $evenement) {
                $evenement = new Evenement($brut);
                $this->em->persist($evenement);
                ++$crees;
            } else {
                $evenement->mettreAJour($brut);
            }
            $vus[$cle] = $evenement;
        }
        $this->em->flush();

        return $crees;
    }
}
