<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PropositionEcriture> */
class PropositionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, PropositionEcriture::class);
    }

    /** @return list<PropositionEcriture> les plus anciennes d'abord */
    public function enAttente(): array
    {
        return array_values($this->findBy(['etat' => EtatProposition::EnAttente], ['id' => 'ASC']));
    }

    /** @return list<PropositionEcriture> en attente, venues de cette origine, les plus anciennes d'abord */
    public function enAttenteDe(string $origine): array
    {
        return array_values($this->findBy(['etat' => EtatProposition::EnAttente, 'origine' => $origine], ['id' => 'ASC']));
    }

    public function nombreEnAttenteDe(string $origine): int
    {
        return $this->count(['etat' => EtatProposition::EnAttente, 'origine' => $origine]);
    }

    /** Plus grand numéro de proposition (0 s'il n'y en a pas) : repère avant un tour de discussion. */
    public function plusGrandId(): int
    {
        return (int) $this->createQueryBuilder('p')->select('MAX(p.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return list<PropositionEcriture> déposées après ce numéro par cette origine, dans l'ordre */
    public function deposeesApres(int $id, string $origine): array
    {
        return array_values($this->createQueryBuilder('p')
            ->where('p.id > :id AND p.origine = :origine')
            ->setParameter('id', $id)
            ->setParameter('origine', $origine)
            ->orderBy('p.id', 'ASC')
            ->getQuery()->getResult());
    }

    /**
     * Prend la proposition, une seule fois : le passage « en attente » → $etat se fait par un UPDATE conditionnel,
     * donc deux clics (ou deux processus) ne l'appliquent pas deux fois.
     *
     * @return bool false si elle n'était plus en attente
     */
    public function reserver(PropositionEcriture $proposition, EtatProposition $etat, \DateTimeImmutable $le): bool
    {
        $lignes = $this->getEntityManager()->createQueryBuilder()
            ->update(PropositionEcriture::class, 'p')
            ->set('p.etat', ':etat')
            ->set('p.traiteLe', ':le')
            ->where('p.id = :id AND p.etat = :attente')
            ->setParameter('etat', $etat->value)
            ->setParameter('le', $le, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $proposition->getId())
            ->setParameter('attente', EtatProposition::EnAttente->value)
            ->getQuery()->execute();
        if (1 !== $lignes) {
            return false;
        }
        $this->getEntityManager()->refresh($proposition);

        return true;
    }
}
