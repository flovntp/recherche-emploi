<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Concordance\EvaluateurConcordance;
use App\Offre\Offre;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Décide quelles offres sont « nouvelles pour cette recherche » : celles qu'elle n'avait jamais vues (aucun lien
 * recherche ↔ offre), même si une autre recherche les connaît déjà. Les liens sont créés ici (le flush est à l'appelant).
 */
class SuiviNouveautes
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RechercheOffreRepository $liens,
        private readonly EvaluateurConcordance $concordance,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Crée le lien des offres jamais vues par la recherche, puis demande leur concordance. Une panne de l'évaluateur est
     * journalisée : elle ne doit jamais interrompre la veille.
     *
     * @param list<Offre> $offres les offres distinctes du passage, déjà enregistrées
     *
     * @return list<Offre> les offres nouvelles pour cette recherche
     */
    public function nouvellesPour(Recherche $recherche, array $offres, \DateTimeImmutable $le): array
    {
        $dejaVues = array_flip($this->liens->dejaVues($recherche, $offres));
        $nouvelles = array_values(array_filter($offres, static fn (Offre $o): bool => !isset($dejaVues[$o->getId()])));
        foreach ($nouvelles as $offre) {
            $this->em->persist(new RechercheOffre($recherche, $offre, $le));
        }
        $this->evaluer($recherche, $nouvelles);

        return $nouvelles;
    }

    /** @param list<Offre> $nouvelles */
    private function evaluer(Recherche $recherche, array $nouvelles): void
    {
        if ([] === $nouvelles) {
            return;
        }
        try {
            $this->concordance->evaluer($recherche, $nouvelles);
        } catch (\Throwable $e) {
            $this->logger->warning('Concordance non calculée pour la recherche {id} : {message}', ['id' => $recherche->getId(), 'message' => $e->getMessage()]);
        }
    }
}
