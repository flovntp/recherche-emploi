<?php

declare(strict_types=1);

namespace App\Recherche;

/** Ce que demande une source pour un intitulé : full remote (sans zone) ou ville + rayon. */
final readonly class CritereRecherche
{
    public function __construct(
        public string $intitule,
        public bool $remote,
        public ?string $ville = null,
        public ?int $rayonKm = null,
    ) {
    }
}
