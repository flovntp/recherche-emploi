<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/** Ce que l'IA renvoie pour une offre : le CV adapté, la lettre, et la langue de l'annonce. */
final class VarianteGeneree
{
    public function __construct(
        public readonly ContenuCv $contenu,
        public readonly string $lettre,
        public readonly ?string $langue,
    ) {
    }
}
