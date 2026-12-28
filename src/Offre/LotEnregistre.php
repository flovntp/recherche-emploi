<?php

declare(strict_types=1);

namespace App\Offre;

/** Ce qu'un lot d'offres enregistré a donné : les offres distinctes touchées (créées ou fusionnées) et combien sont inédites. */
final readonly class LotEnregistre
{
    /** @param list<Offre> $offres */
    public function __construct(
        public array $offres,
        public int $creees,
    ) {
    }
}
