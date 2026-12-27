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
        // LOWER : même ordre sous SQLite et PostgreSQL, indépendant de la casse.
        return array_values($this->createQueryBuilder('m')->orderBy('LOWER(m.libelle)', 'ASC')->addOrderBy('m.id', 'ASC')->getQuery()->getResult());
    }

    public function trouverParSlug(string $slug): ?Metier
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
