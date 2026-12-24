<?php

declare(strict_types=1);

namespace App\Reglages;

use Doctrine\ORM\EntityManagerInterface;

/** Lecture et enregistrement de l'unique ligne de réglages. */
class StockReglages
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function charger(): Reglages
    {
        $reglages = $this->em->find(Reglages::class, Reglages::ID_UNIQUE);
        if (null === $reglages) {
            $reglages = new Reglages();
            $this->em->persist($reglages);
        }

        return $reglages;
    }

    public function enregistrer(): void
    {
        $this->em->flush();
    }
}
