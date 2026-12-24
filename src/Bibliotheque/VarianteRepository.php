<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Offre\Offre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VarianteCv> */
class VarianteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, VarianteCv::class);
    }

    public function trouver(Metier $metier, Offre $offre): ?VarianteCv
    {
        return $this->findOneBy(['metier' => $metier, 'offre' => $offre]);
    }
}
