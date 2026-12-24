<?php

declare(strict_types=1);

namespace App\Ia;

use App\Reglages\StockReglages;

/** Réglages des fournisseurs d'IA stockés en base, avec repli sur les valeurs par défaut. */
class ReglagesIa
{
    public function __construct(private readonly StockReglages $stock)
    {
    }

    public function pour(string $identifiant, string $binaireParDefaut): ParametresFournisseur
    {
        $saisi = $this->stock->charger()->getParametresIa()[$identifiant] ?? [];
        $binaire = trim((string) ($saisi['binaire'] ?? ''));
        $delai = (int) ($saisi['delai'] ?? ParametresFournisseur::DELAI_PAR_DEFAUT);

        return new ParametresFournisseur(
            '' === $binaire ? $binaireParDefaut : $binaire,
            max(ParametresFournisseur::DELAI_MIN, min(ParametresFournisseur::DELAI_MAX, $delai)),
        );
    }

    public function identifiantActif(): ?string
    {
        return $this->stock->charger()->getFournisseurActif();
    }
}
