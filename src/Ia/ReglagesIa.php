<?php

declare(strict_types=1);

namespace App\Ia;

use App\Reglages\StockReglages;

/**
 * Réglages des fournisseurs d'IA stockés en base, avec repli sur les valeurs par défaut.
 * Le programme lancé n'en fait pas partie : il ne se choisit que dans la configuration du serveur (CLAUDE_BIN…),
 * jamais depuis une page web. Un chemin enregistré par une ancienne version est ignoré.
 */
class ReglagesIa
{
    public function __construct(private readonly StockReglages $stock)
    {
    }

    public function pour(string $identifiant, string $binaireParDefaut): ParametresFournisseur
    {
        $saisi = $this->stock->charger()->getParametresIa()[$identifiant] ?? [];
        $delai = (int) ($saisi['delai'] ?? ParametresFournisseur::DELAI_PAR_DEFAUT);

        return new ParametresFournisseur(
            $binaireParDefaut,
            max(ParametresFournisseur::DELAI_MIN, min(ParametresFournisseur::DELAI_MAX, $delai)),
        );
    }

    public function identifiantActif(): ?string
    {
        return $this->stock->charger()->getFournisseurActif();
    }
}
