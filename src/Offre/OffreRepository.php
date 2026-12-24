<?php

declare(strict_types=1);

namespace App\Offre;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Offre> */
class OffreRepository extends ServiceEntityRepository
{
    public const LIMITE = 300;

    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Offre::class);
    }

    public function trouverParEmpreinte(string $empreinte): ?Offre
    {
        return $this->findOneBy(['empreinte' => $empreinte]);
    }

    public function trouverParLien(string $source, string $idExterne): ?Offre
    {
        return $this->createQueryBuilder('o')
            ->join('o.liens', 'l')
            ->where('l.source = :source AND l.idExterne = :id')
            ->setParameter('source', $source)
            ->setParameter('id', $idExterne)
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /** @return list<Offre> */
    public function rechercher(FiltreOffres $filtre, ?\DateTimeImmutable $referenceNouvelles): array
    {
        $qb = $this->createQueryBuilder('o')
            ->addSelect('COALESCE(o.publieeLe, o.premiereVue) AS HIDDEN date_tri')
            ->orderBy('date_tri', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults(self::LIMITE);
        $this->appliquerTexte($qb, $filtre);
        $this->appliquerAttributs($qb, $filtre);
        if ($filtre->nouvellesSeulement && null !== $referenceNouvelles) {
            $qb->andWhere('o.premiereVue > :reference')->setParameter('reference', $referenceNouvelles);
        }

        return array_values($qb->getQuery()->getResult());
    }

    public function compterNouvelles(?\DateTimeImmutable $reference): int
    {
        $qb = $this->createQueryBuilder('o')->select('COUNT(o.id)')->where('o.ecartee = false AND o.expiree = false');
        if (null !== $reference) {
            $qb->andWhere('o.premiereVue > :reference')->setParameter('reference', $reference);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** @return list<string> les types de contrat présents en base, pour le filtre */
    public function contrats(): array
    {
        $lignes = $this->createQueryBuilder('o')->select('DISTINCT o.contrat')
            ->where('o.contrat IS NOT NULL')->orderBy('o.contrat')->getQuery()->getSingleColumnResult();

        return array_values(array_map('strval', $lignes));
    }

    private function appliquerTexte(QueryBuilder $qb, FiltreOffres $filtre): void
    {
        $texte = trim((string) $filtre->texte);
        if ('' !== $texte) {
            $motif = '%'.str_replace(['%', '_', '\\'], '', mb_strtolower($texte)).'%';
            $qb->andWhere('LOWER(o.intitule) LIKE :texte OR LOWER(o.entreprise) LIKE :texte')
                ->setParameter('texte', $motif);
        }
        if (null !== $filtre->source && '' !== $filtre->source) {
            $qb->andWhere('EXISTS (SELECT 1 FROM '.OffreSource::class.' ls WHERE ls.offre = o AND ls.source = :source)')
                ->setParameter('source', $filtre->source);
        }
    }

    private function appliquerAttributs(QueryBuilder $qb, FiltreOffres $filtre): void
    {
        if (null !== $filtre->contrat && '' !== $filtre->contrat) {
            $qb->andWhere('o.contrat = :contrat')->setParameter('contrat', $filtre->contrat);
        }
        if (FiltreOffres::LIEU_REMOTE === $filtre->lieu) {
            $qb->andWhere('o.remote = true');
        } elseif (FiltreOffres::LIEU_ZONE === $filtre->lieu) {
            $qb->andWhere('o.remote = false');
        }
        $qb->andWhere('o.ecartee = :ecartee')->setParameter('ecartee', $filtre->ecartees);
        if ($filtre->masquerExpirees) {
            $qb->andWhere('o.expiree = false');
        }
    }
}
