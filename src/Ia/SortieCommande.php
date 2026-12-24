<?php

declare(strict_types=1);

namespace App\Ia;

final readonly class SortieCommande
{
    public function __construct(
        public int $code,
        public string $sortie,
        public string $erreurs,
    ) {
    }

    public function reussie(): bool
    {
        return 0 === $this->code;
    }
}
