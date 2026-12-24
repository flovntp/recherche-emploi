<?php

declare(strict_types=1);

namespace App\Profil;

use Doctrine\ORM\EntityManagerInterface;

/** Lecture et enregistrement de l'unique profil. */
class StockProfil
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function charger(): Profil
    {
        $profil = $this->em->find(Profil::class, Profil::ID_UNIQUE);
        if (null === $profil) {
            $profil = new Profil();
            $this->em->persist($profil);
        }

        return $profil;
    }

    public function enregistrer(): void
    {
        $this->em->flush();
    }
}
