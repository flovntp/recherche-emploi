<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Ia\FournisseurIa;

/** Ce qui sert à tous les lots d'un passage : le fournisseur actif, le profil exporté et son empreinte. */
final class ContexteAnalyse
{
    /** @param array<string, mixed> $profil */
    public function __construct(
        public readonly FournisseurIa $fournisseur,
        public readonly array $profil,
        public readonly string $empreinteProfil,
    ) {
    }
}
