<?php

declare(strict_types=1);

namespace App\Offre;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Marque les offres « expirées » : date d'expiration connue dépassée, ou plus renvoyée par aucune de ses sources
 * pendant N exécutions complètes de la veille.
 */
class MarqueurExpiration
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(int:OFFRE_ABSENCES_MAX)%')] private readonly int $absencesMax,
    ) {
    }

    /**
     * À appeler après une exécution complète : un lien dont la dernière vue précède $debutExecution n'a pas été
     * renvoyé. Seules les sources qui ont répondu (et renvoyé au moins une offre) comptent, pour qu'une panne
     * de source ne fasse pas expirer tout son catalogue.
     *
     * @param list<string> $sourcesFiables
     *
     * @return int le nombre d'offres nouvellement marquées expirées
     */
    public function marquer(\DateTimeImmutable $debutExecution, array $sourcesFiables): int
    {
        $absents = [] === $sourcesFiables ? [] : $this->liensAbsents($debutExecution, $sourcesFiables);
        $candidates = [];
        foreach ($absents as $lien) {
            $lien->ajouterAbsence();
            $candidates[spl_object_id($lien->getOffre())] = $lien->getOffre();
        }
        foreach ($this->offresAvecDateDepassee($debutExecution) as $offre) {
            $candidates[spl_object_id($offre)] = $offre;
        }
        $expirees = 0;
        foreach ($candidates as $offre) {
            if (!$offre->isExpiree() && $offre->devraitExpirer($this->absencesMax, $debutExecution)) {
                $offre->setExpiree(true);
                ++$expirees;
            }
        }
        $this->em->flush();

        return $expirees;
    }

    /**
     * @param list<string> $sources
     *
     * @return list<OffreSource>
     */
    private function liensAbsents(\DateTimeImmutable $debut, array $sources): array
    {
        return array_values($this->em->createQueryBuilder()
            ->select('l', 'o')->from(OffreSource::class, 'l')->join('l.offre', 'o')
            ->where('l.source IN (:sources) AND l.derniereVue < :debut')
            ->setParameter('sources', $sources)->setParameter('debut', $debut)
            ->getQuery()->getResult());
    }

    /** @return list<Offre> */
    private function offresAvecDateDepassee(\DateTimeImmutable $maintenant): array
    {
        return array_values($this->em->createQueryBuilder()
            ->select('o')->from(Offre::class, 'o')
            ->where('o.expiree = false AND o.expireLe IS NOT NULL AND o.expireLe < :maintenant')
            ->setParameter('maintenant', $maintenant)
            ->getQuery()->getResult());
    }
}
