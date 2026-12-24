<?php

declare(strict_types=1);

namespace App\Offre;

/** Ce qu'une source renvoie pour une recherche : les offres reçues, et si ce sont tous ses résultats. */
final readonly class ResultatSource
{
    /**
     * @param list<OffreBrute> $offres
     * @param bool             $complet faux si la source signale plus de résultats que ceux reçus : une offre
     *                                  absente ne prouve alors rien (elle peut être au-delà de la première page)
     */
    public function __construct(
        public array $offres,
        public bool $complet = true,
    ) {
    }
}
