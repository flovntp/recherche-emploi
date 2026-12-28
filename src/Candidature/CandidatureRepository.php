<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Offre\Offre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    /**
     * Candidatures relançables dont la relance est prévue après $apres (exclu) et au plus tard $jusqua (inclus).
     *
     * @return list<Candidature> la relance la plus ancienne d'abord
     */
    public function relancesEchues(\DateTimeImmutable $apres, \DateTimeImmutable $jusqua): array
    {
        $statuts = array_values(array_filter(StatutCandidature::cases(), static fn (StatutCandidature $s): bool => $s->relancable()));

        return $this->createQueryBuilder('c')
            ->where('c.relancePrevue > :apres')
            ->andWhere('c.relancePrevue <= :jusqua')
            ->andWhere('c.statut IN (:statuts)')
            ->setParameter('apres', $apres, Types::DATE_IMMUTABLE)
            ->setParameter('jusqua', $jusqua, Types::DATE_IMMUTABLE)
            ->setParameter('statuts', $statuts)
            ->orderBy('c.relancePrevue', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function trouverPourOffre(Offre $offre): ?Candidature
    {
        return $this->findOneBy(['offre' => $offre]);
    }
}
