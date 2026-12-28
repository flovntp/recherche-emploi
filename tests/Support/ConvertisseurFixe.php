<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Devise\ConvertisseurEuros;

/** Taux fixes et fictifs, sans réseau ; compte les conversions qui auraient demandé un taux. */
final class ConvertisseurFixe implements ConvertisseurEuros
{
    public int $demandes = 0;

    /** @param array<string, float> $taux 1 EUR = tant d'unités de la devise */
    public function __construct(private readonly array $taux = [])
    {
    }

    public function enEuros(int $montant, ?string $devise): ?int
    {
        if (null === $devise || self::EURO === $devise) {
            return $montant;
        }
        ++$this->demandes;

        return isset($this->taux[$devise]) ? (int) round($montant / $this->taux[$devise]) : null;
    }
}
