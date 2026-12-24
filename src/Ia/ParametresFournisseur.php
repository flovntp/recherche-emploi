<?php

declare(strict_types=1);

namespace App\Ia;

/** Réglages effectifs d'un fournisseur : chemin du programme et délai maximal (secondes). */
final readonly class ParametresFournisseur
{
    public const DELAI_PAR_DEFAUT = 180;
    public const DELAI_MIN = 5;
    public const DELAI_MAX = 1800;

    public function __construct(
        public string $binaire,
        public int $delai = self::DELAI_PAR_DEFAUT,
    ) {
    }
}
