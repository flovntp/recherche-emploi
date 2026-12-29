<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Candidature\Candidature;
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

    public function derniere(Offre $offre): ?VarianteCv
    {
        return $this->findOneBy(['offre' => $offre], ['creeLe' => 'DESC', 'id' => 'DESC']);
    }

    /** Jointe à une candidature déjà envoyée : elle est la trace de ce qui a été envoyé. */
    public function estFigee(VarianteCv $variante): bool
    {
        if (null === $variante->getId()) {
            return false;
        }
        foreach ($this->getEntityManager()->getRepository(Candidature::class)->findBy(['variante' => $variante]) as $candidature) {
            if ($candidature->getStatut()->estEnvoyee()) {
                return true;
            }
        }

        return false;
    }
}
