<?php

declare(strict_types=1);

namespace App\Devise;

/** Convertit un montant en euros, au dernier taux connu. */
interface ConvertisseurEuros
{
    public const EURO = 'EUR';

    /**
     * Le montant en euros. Devise nulle (inconnue) ou euro : le montant tel quel, sans aucun appel.
     * Null : la devise est connue mais aucun taux n'est disponible pour elle.
     */
    public function enEuros(int $montant, ?string $devise): ?int;
}
