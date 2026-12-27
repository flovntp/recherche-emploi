<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Configuration\EtatSecret;

/** Ce que l'étape 3 montre d'une source d'offres : état seulement (configurée, absente, en erreur), jamais une clé (R32). */
final readonly class CarteSource
{
    /**
     * @param array<string, string> $champs libellé du champ de saisie, par nom de secret
     */
    public function __construct(
        public string $identifiant,
        public string $nom,
        public bool $facultative,
        public string $description,
        public string $lien,
        public string $libelleLien,
        public array $champs,
        public EtatSecret $etat,
        public ?string $erreur,
        public ?string $quota = null,
    ) {
    }
}
