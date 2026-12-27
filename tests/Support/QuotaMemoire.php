<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Offre\Quota\AppelSource;
use App\Offre\Quota\QuotaMensuel;

/**
 * Compteur de quota gardé en mémoire (sans base de données) : même logique que QuotaMensuel.
 * Le gestionnaire d'entités reçu (un double de test) n'est jamais utilisé.
 */
final class QuotaMemoire extends QuotaMensuel
{
    /** @var array<string, AppelSource> */
    private array $lignes = [];

    protected function ligne(string $source, string $cle): AppelSource
    {
        return $this->lignes[$source.'|'.$cle] ??= new AppelSource($source, $cle);
    }

    protected function enregistrer(): void
    {
    }
}
