<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Offre\Offre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AnalyseConcordance> */
class AnalyseConcordanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, AnalyseConcordance::class);
    }

    public function pourOffre(Offre $offre): ?AnalyseConcordance
    {
        return null === $offre->getId() ? null : $this->findOneBy(['offre' => $offre]);
    }

    /**
     * Les analyses de ces offres, en une seule requête.
     *
     * @param list<Offre> $offres
     *
     * @return array<int, AnalyseConcordance> indexées par l'identifiant de l'offre
     */
    public function parOffres(array $offres): array
    {
        $ids = array_values(array_filter(array_map(static fn (Offre $o): ?int => $o->getId(), $offres)));
        if ([] === $ids) {
            return [];
        }
        $analyses = $this->getEntityManager()
            ->createQuery('SELECT a FROM '.AnalyseConcordance::class.' a WHERE IDENTITY(a.offre) IN (:offres)')
            ->setParameter('offres', $ids, ArrayParameterType::INTEGER)
            ->getResult();
        $parOffre = [];
        foreach ($analyses as $analyse) {
            $parOffre[(int) $analyse->getOffre()->getId()] = $analyse;
        }

        return $parOffre;
    }

    /** @return list<AnalyseConcordance> */
    public function toutes(): array
    {
        return array_values($this->findAll());
    }
}
