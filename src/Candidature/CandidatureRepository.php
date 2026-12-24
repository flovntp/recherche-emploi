<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Offre\Offre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Candidature> */
class CandidatureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Candidature::class);
    }

    /** @return list<Candidature> la plus récemment modifiée d'abord */
    public function toutes(): array
    {
        return $this->findBy([], ['majLe' => 'DESC', 'id' => 'DESC']);
    }

    public function trouverPourOffre(Offre $offre): ?Candidature
    {
        return $this->findOneBy(['offre' => $offre]);
    }
}
