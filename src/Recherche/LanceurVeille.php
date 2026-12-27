<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Evenement\ActualisationEvenements;
use App\Offre\MarqueurExpiration;
use App\Reglages\StockReglages;
use Symfony\Component\Clock\ClockInterface;

/** Exécute toutes les recherches actives, puis marque les offres expirées. Appelé par le planning et par la commande. */
class LanceurVeille
{
    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly ExecutionRecherche $execution,
        private readonly MarqueurExpiration $expiration,
        private readonly StockReglages $reglages,
        private readonly ClockInterface $horloge,
        private readonly ActualisationEvenements $evenements,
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
        $actives = $this->recherches->actives();
        foreach ($actives as $recherche) {
            $resultat = $this->execution->executer($recherche, $debut, true);
            $nouvelles += $resultat->nouvelles;
            $erreurs = [...$erreurs, ...$resultat->erreurs];
            $avecOffres = [...$avecOffres, ...$resultat->sourcesAvecOffres];
            $enErreur = [...$enErreur, ...$resultat->sourcesEnErreur];
            $tronquees = [...$tronquees, ...$resultat->sourcesTronquees];
        }
        // Une source en panne ou dont les résultats sont tronqués ne prouve l'absence d'aucune offre.
        $fiables = array_values(array_diff(array_unique($avecOffres), $enErreur, $tronquees));
        $expirees = $this->expiration->marquer($debut, $fiables);
        $erreurs = [...$erreurs, ...$this->actualiserEvenements()];
        $this->reglages->charger()->setDerniereVeille($debut);
        $this->reglages->enregistrer();

        return ['nouvelles' => $nouvelles, 'erreurs' => array_values(array_unique($erreurs)), 'expirees' => $expirees, 'recherches' => count($actives)];
    }

    /**
     * Les événements suivent la veille, mais leur absence de configuration n'est pas une erreur de la veille.
     *
     * @return list<string>
     */
    private function actualiserEvenements(): array
    {
        $bilan = $this->evenements->actualiser();

        return array_values(array_filter($bilan['erreurs'], static fn (string $e): bool => !in_array($e, [ActualisationEvenements::NON_CONFIGUREE, ActualisationEvenements::AUCUNE_ZONE], true)));
    }
}
