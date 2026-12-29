<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Evenement\ActualisationEvenements;
use App\Offre\MarqueurExpiration;
use App\Reglages\StockReglages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Exécute toutes les recherches actives, puis marque les offres expirées. Appelé par le planning et par la commande. */
class LanceurVeille
{
    public const ECHEC_RECHERCHE = 'La recherche « %s » a échoué ; les autres ont continué.';
    public const ECHEC_EVENEMENTS = 'Les événements n\'ont pas pu être actualisés.';
    public const ECHEC_EXPIRATIONS = 'Les offres expirées n\'ont pas pu être vérifiées.';

    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly ExecutionRecherche $execution,
        private readonly MarqueurExpiration $expiration,
        private readonly StockReglages $reglages,
        private readonly ClockInterface $horloge,
        private readonly ActualisationEvenements $evenements,
        private readonly EntityManagerInterface $em,
        private readonly PassageIsole $passage,
    ) {
    }

    /** @return array{nouvelles: int, erreurs: list<string>, expirees: int, recherches: int} */
    public function lancer(): array
    {
        $debut = $this->horloge->now();
        $nouvelles = 0;
        $erreurs = [];
        $avecOffres = [];
        $enErreur = [];
        $tronquees = [];
        $echec = false;
        // Les identifiants seulement : après un échec, les entités chargées avant sont détachées.
        $actives = array_map(static fn (Recherche $r): int => (int) $r->getId(), $this->recherches->actives());
        foreach ($actives as $id) {
            $resultat = $this->executerRecherche($id, $debut);
            if (is_string($resultat)) {
                $erreurs[] = $resultat;
                $echec = true;
                continue;
            }
            $nouvelles += $resultat->nouvelles;
            $erreurs = [...$erreurs, ...$resultat->erreurs];
            $avecOffres = [...$avecOffres, ...$resultat->sourcesAvecOffres];
            $enErreur = [...$enErreur, ...$resultat->sourcesEnErreur];
            $tronquees = [...$tronquees, ...$resultat->sourcesTronquees];
        }
        // Une source en panne ou dont les résultats sont tronqués ne prouve l'absence d'aucune offre ; une recherche
        // qui a échoué non plus, quelle que soit la source.
        $fiables = $echec ? [] : array_values(array_diff(array_unique($avecOffres), $enErreur, $tronquees));
        $expirees = $this->passage->tenter(fn (): int => $this->expiration->marquer($debut, $fiables), self::ECHEC_EXPIRATIONS);
        if (null === $expirees) {
            $erreurs[] = self::ECHEC_EXPIRATIONS;
        }
        $erreurs = [...$erreurs, ...$this->actualiserEvenements()];
        // Notée même après un échec : sinon tout recommencerait dix minutes plus tard.
        $this->reglages->charger()->setDerniereVeille($debut);
        $this->reglages->enregistrer();

        return ['nouvelles' => $nouvelles, 'erreurs' => array_values(array_unique($erreurs)), 'expirees' => $expirees ?? 0, 'recherches' => count($actives)];
    }

    /** @return ResultatExecution|string le bilan de la recherche, ou le message de son échec */
    private function executerRecherche(int $id, \DateTimeImmutable $debut): ResultatExecution|string
    {
        $recherche = $this->recherches->find($id);
        if (null === $recherche) {
            return new ResultatExecution(0);
        }
        $message = sprintf(self::ECHEC_RECHERCHE, $recherche->titre());

        return $this->passage->tenter(fn (): ResultatExecution => $this->execution->executer($recherche, $debut, true), $message)
            ?? $this->noterEchec($id, $debut, $message);
    }

    /** Note l'échec sur la recherche, relue car l'EntityManager a été remis à neuf. */
    private function noterEchec(int $id, \DateTimeImmutable $debut, string $message): string
    {
        $this->passage->tenter(function () use ($id, $debut, $message): int {
            $this->recherches->find($id)?->noterExecution($debut, 0, $message);
            $this->em->flush();

            return $id;
        }, $message);

        return $message;
    }

    /**
     * Les événements suivent la veille, mais leur absence de configuration n'est pas une erreur de la veille.
     *
     * @return list<string>
     */
    private function actualiserEvenements(): array
    {
        $bilan = $this->passage->tenter(fn (): array => $this->evenements->actualiser(), self::ECHEC_EVENEMENTS);
        if (null === $bilan) {
            return [self::ECHEC_EVENEMENTS];
        }

        return array_values(array_filter($bilan['erreurs'], static fn (string $e): bool => !in_array($e, [ActualisationEvenements::NON_CONFIGUREE, ActualisationEvenements::AUCUNE_ZONE], true)));
    }
}
