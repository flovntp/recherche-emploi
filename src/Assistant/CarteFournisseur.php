<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Configuration\EtatSecret;

/** Ce que l'étape 1 montre d'un agent d'IA : détection, consignes à copier, état du jeton (jamais sa valeur). */
final readonly class CarteFournisseur
{
    /**
     * @param list<string> $commandes consignes à copier (commandes, lignes du fichier .env ; jamais un secret)
     * @param list<string> $libelles  libellé visible de chaque commande, dans le même ordre ; vide si aucun
     */
    public function __construct(
        public string $identifiant,
        public string $nom,
        public bool $disponible,
        public ?string $version,
        public ?string $attendu,
        public string $explication,
        public array $commandes,
        public ?string $secretNom,
        public ?EtatSecret $etatSecret,
        public bool $actif,
        public array $libelles = [],
    ) {
    }
}
