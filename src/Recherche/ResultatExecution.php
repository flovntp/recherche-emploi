<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Offre;

/** Bilan de l'exécution d'une recherche. */
final readonly class ResultatExecution
{
    /**
     * @param int          $nouvelles        offres nouvelles pour cette recherche (jamais vues par elle, même si une autre les connaît)
     * @param list<Offre>  $offresNouvelles  ces offres elles-mêmes
     * @param list<Offre>  $offresTrouvees   toutes les offres renvoyées par ce passage, déjà connues comprises
     * @param list<string> $erreurs          messages lisibles, sans doublon
     * @param list<string> $sourcesAvecOffres sources qui ont renvoyé au moins une offre
     * @param list<string> $sourcesEnErreur   sources qui ont échoué
     * @param list<string> $sourcesTronquees  sources qui ont signalé plus de résultats que ceux reçus
     */
    public function __construct(
        public int $nouvelles,
        public array $erreurs = [],
        public array $sourcesAvecOffres = [],
        public array $sourcesEnErreur = [],
        public array $sourcesTronquees = [],
        public array $offresNouvelles = [],
        public array $offresTrouvees = [],
    ) {
    }
}
