<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\RechercheOffre;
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
            ->setMaxResults(self::LIMITE);
        $this->trier($qb, $filtre->tri);
        $this->appliquerTexte($qb, $filtre);
        $this->appliquerAttributs($qb, $filtre);
        $this->masquerAjoutsALaMain($qb);
        if ($filtre->nouvellesSeulement && null !== $referenceNouvelles) {
            $qb->andWhere('o.premiereVue > :reference')->setParameter('reference', $referenceNouvelles);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * L'ordre de la liste, qui décide aussi des offres gardées par LIMITE. Pour le salaire, il est approximatif (devises
     * différentes, montants écrits dans le seul texte) : TriSalaire fait ensuite l'ordre final.
     */
    private function trier(QueryBuilder $qb, TriOffres $tri): void
    {
        match ($tri) {
            // La date d'ajout décide du badge « Nouvelle » : les nouvelles offres sont donc en tête.
            TriOffres::Ajout => $qb->addOrderBy('o.premiereVue', 'DESC'),
            TriOffres::Annonce => $qb->addSelect('COALESCE(o.publieeLe, o.premiereVue) AS HIDDEN date_tri')
                ->addOrderBy('date_tri', 'DESC'),
            TriOffres::Salaire => $qb->addSelect('CASE WHEN o.salaireMin IS NULL AND o.salaireMax IS NULL AND o.salaireTexte IS NULL THEN 1 ELSE 0 END AS HIDDEN sans_salaire')
                ->addSelect('COALESCE(o.salaireMax, o.salaireMin, 0) AS HIDDEN montant_tri')
                ->addOrderBy('sans_salaire', 'ASC')
                ->addOrderBy('montant_tri', 'DESC')
                ->addOrderBy('o.premiereVue', 'DESC'),
        };
        $qb->addOrderBy('o.id', 'DESC');
    }

    /** @return list<Offre> les favoris, le plus récemment ajouté d'abord ; les offres expirées restent */
    public function favoris(): array
    {
        return array_values($this->createQueryBuilder('o')
            ->where('o.favoriLe IS NOT NULL')
            ->orderBy('o.favoriLe', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()->getResult());
    }

    public function nombreFavoris(): int
    {
        return (int) $this->createQueryBuilder('o')->select('COUNT(o.id)')
            ->where('o.favoriLe IS NOT NULL')->getQuery()->getSingleScalarResult();
    }

    /** @return list<string> les types de contrat présents en base, pour le filtre */
    public function contrats(): array
    {
        $lignes = $this->createQueryBuilder('o')->select('DISTINCT o.contrat')
            ->where('o.contrat IS NOT NULL')->orderBy('o.contrat')->getQuery()->getSingleColumnResult();

        return array_values(array_map('strval', $lignes));
    }

    /** Une annonce collée n'est pas une trouvaille de la veille ; une offre sans aucun lien reste visible. */
    private function masquerAjoutsALaMain(QueryBuilder $qb): void
    {
        $qb->andWhere(sprintf(
            'NOT EXISTS (SELECT 1 FROM %1$s la WHERE la.offre = o AND la.source = :ajout) OR EXISTS (SELECT 1 FROM %1$s lv WHERE lv.offre = o AND lv.source <> :ajout)',
            OffreSource::class,
        ))->setParameter('ajout', Offre::SOURCE_AJOUT);
    }

    private function appliquerTexte(QueryBuilder $qb, FiltreOffres $filtre): void
    {
        $texte = trim((string) $filtre->texte);
        if ('' !== $texte) {
            $motif = '%'.str_replace(['%', '_', '\\'], '', mb_strtolower($texte)).'%';
            $qb->andWhere('LOWER(o.intitule) LIKE :texte OR LOWER(o.entreprise) LIKE :texte')
                ->setParameter('texte', $motif);
        }
        if (null !== $filtre->recherche) {
            $qb->andWhere('EXISTS (SELECT 1 FROM '.RechercheOffre::class.' ro WHERE ro.offre = o AND ro.recherche = :recherche)')
                ->setParameter('recherche', $filtre->recherche);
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
