<?php

declare(strict_types=1);

namespace App\Ia;

/** Résultat lisible d'un test de connexion. */
final readonly class ResultatTest
{
    public function __construct(
        public bool $reussi,
        public string $message,
    ) {
    }
}
