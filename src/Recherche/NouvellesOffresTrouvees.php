<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Offre;

/**
 * Événement applicatif : une recherche vient de trouver des offres qu'elle n'avait jamais vues (une autre recherche
 * a pu les voir). Il est envoyé après le calcul de concordance : voir NotifierNouvellesOffres, qui filtre et notifie.
 */
final readonly class NouvellesOffresTrouvees
{
    /** @param list<Offre> $offres les offres nouvelles pour cette recherche, avant filtrage par salaire ou concordance */
    public function __construct(
        public int $nombre,
        public Recherche $recherche,
        public array $offres = [],
    ) {
    }
}
