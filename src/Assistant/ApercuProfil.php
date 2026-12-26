<?php

declare(strict_types=1);

namespace App\Assistant;

/** Résumé du profil montré à la relecture de l'étape 2. */
final readonly class ApercuProfil
{
    /**
     * @param list<string> $entreprises
     * @param list<string> $competences
     */
    public function __construct(
        public ?string $nom,
        public ?string $titre,
        public ?string $ville,
        public int $experiences,
        public array $entreprises,
        public array $competences,
    ) {
    }
}
