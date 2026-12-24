<?php

declare(strict_types=1);

namespace App\Recherche;

/**
 * Événement applicatif : une recherche vient de trouver des offres jamais vues.
 * Le lot « notifications push » s'y abonne (EventSubscriber ou #[AsEventListener]).
 */
final readonly class NouvellesOffresTrouvees
{
    public function __construct(
        public int $nombre,
        public Recherche $recherche,
    ) {
    }
}
