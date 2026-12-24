<?php

declare(strict_types=1);

namespace App\Recherche;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Recherche> */
class RechercheRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Recherche::class);
    }

    /** @return list<Recherche> */
    public function toutes(): array
    {
        return array_values($this->findBy([], ['id' => 'ASC']));
    }

    /** @return list<Recherche> */
    public function actives(): array
    {
        return array_values($this->findBy(['active' => true], ['id' => 'ASC']));
    }
}
