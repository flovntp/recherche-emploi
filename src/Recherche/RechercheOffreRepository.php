<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Offre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<RechercheOffre> */
class RechercheOffreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, RechercheOffre::class);
    }

    /**
     * @param list<Offre> $offres
     *
     * @return list<int> les identifiants, parmi ces offres, que la recherche a déjà vus
     */
    public function dejaVues(Recherche $recherche, array $offres): array
    {
        if ([] === $offres) {
            return [];
        }
        $ids = $this->query('SELECT IDENTITY(l.offre) FROM '.RechercheOffre::class.' l WHERE l.recherche = :recherche AND IDENTITY(l.offre) IN (:offres)')
            ->setParameter('recherche', $recherche)
            ->setParameter('offres', $this->identifiants($offres), ArrayParameterType::INTEGER)
            ->getSingleColumnResult();

        return array_values(array_map('intval', $ids));
    }

    /** @return list<Offre> toutes les offres vues par la recherche */
    public function offresDe(Recherche $recherche): array
    {
        return array_values($this->query('SELECT o FROM '.Offre::class.' o WHERE EXISTS (SELECT 1 FROM '.RechercheOffre::class.' l WHERE l.offre = o AND l.recherche = :recherche)')
            ->setParameter('recherche', $recherche)
            ->getResult());
    }

    /**
     * La recherche oublie ces offres ; elles restent en base (autres recherches, favoris, liste complète).
     *
     * @param list<Offre> $offres
     */
    public function oublier(Recherche $recherche, array $offres): void
    {
        if ([] === $offres) {
            return;
        }
        $this->query('DELETE FROM '.RechercheOffre::class.' l WHERE l.recherche = :recherche AND IDENTITY(l.offre) IN (:offres)')
            ->setParameter('recherche', $recherche)
            ->setParameter('offres', $this->identifiants($offres), ArrayParameterType::INTEGER)
            ->execute();
    }

    /** @param list<Offre> $offres */
    public function marquerNotifiees(Recherche $recherche, array $offres, \DateTimeImmutable $le): void
    {
        if ([] === $offres) {
            return;
        }
        $this->query('UPDATE '.RechercheOffre::class.' l SET l.notifieeLe = :le WHERE l.recherche = :recherche AND IDENTITY(l.offre) IN (:offres)')
            ->setParameter('le', $le)
            ->setParameter('recherche', $recherche)
            ->setParameter('offres', $this->identifiants($offres), ArrayParameterType::INTEGER)
            ->execute();
    }

    /**
     * @param list<Offre> $offres
     *
     * @return list<int>
     */
    private function identifiants(array $offres): array
    {
        return array_map(static fn (Offre $o): int => (int) $o->getId(), $offres);
    }

    private function query(string $dql): Query
    {
        return $this->getEntityManager()->createQuery($dql);
    }
}
