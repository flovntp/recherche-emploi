<?php

declare(strict_types=1);

namespace App\Evenement;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Evenement> */
class EvenementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Evenement::class);
    }

    public function trouverParExterne(string $source, string $idExterne): ?Evenement
    {
        return $this->findOneBy(['source' => $source, 'idExterne' => $idExterne]);
    }

    /**
     * Les événements à venir (date non passée), du plus proche au plus lointain.
     *
     * @return list<Evenement>
     */
    public function aVenir(\DateTimeImmutable $maintenant, ?TypeEvenement $type, bool $suivisSeulement): array
    {
        $qb = $this->createQueryBuilder('e')
            ->where('e.date >= :maintenant')->setParameter('maintenant', $maintenant)
            ->orderBy('e.date', 'ASC');
        if (null !== $type) {
            $qb->andWhere('e.type = :type')->setParameter('type', $type);
        }
        if ($suivisSeulement) {
            $qb->andWhere('e.suivi = true');
        }

        return array_values($qb->getQuery()->getResult());
    }

    /** Oublie les événements non suivis (la zone a changé) ; ceux que l'on suit restent. */
    public function retirerNonSuivis(): void
    {
        $this->createQueryBuilder('e')->delete()->where('e.suivi = false')->getQuery()->execute();
    }

    public function compterSuivis(\DateTimeImmutable $maintenant): int
    {
        return (int) $this->createQueryBuilder('e')->select('COUNT(e.id)')
            ->where('e.suivi = true AND e.date >= :maintenant')->setParameter('maintenant', $maintenant)
            ->getQuery()->getSingleScalarResult();
    }
}
