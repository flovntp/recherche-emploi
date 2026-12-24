<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Metier> */
class MetierRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Metier::class);
    }

    /** @return list<Metier> */
    public function tous(): array
    {
        return $this->findBy([], ['libelle' => 'ASC']);
    }

    public function trouverParSlug(string $slug): ?Metier
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
