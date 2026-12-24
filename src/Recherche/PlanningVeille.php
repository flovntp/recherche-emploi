<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Reglages\StockReglages;

/**
 * Décide si la veille doit tourner. Le planning se réveille à intervalle fixe (voir App\Schedule) et interroge
 * ce service : la fréquence réglée en base s'applique donc tout de suite, sans redémarrer le consommateur.
 */
class PlanningVeille
{
    private const SECONDES_PAR_JOUR = 86400;
    /** Tolérance : un réveil qui tombe un peu avant l'échéance ne repousse pas l'exécution d'un cycle entier. */
    public const TOLERANCE_SECONDES = 300;

    public function __construct(private readonly StockReglages $reglages)
    {
    }

    public function intervalleSecondes(): int
    {
        $parJour = max(1, $this->reglages->charger()->getExecutionsParJour());

        return intdiv(self::SECONDES_PAR_JOUR, $parJour);
    }

    public function estDue(\DateTimeImmutable $maintenant): bool
    {
        $derniere = $this->reglages->charger()->getDerniereVeille();
        if (null === $derniere) {
            return true;
        }

        return $maintenant->getTimestamp() - $derniere->getTimestamp() >= $this->intervalleSecondes() - self::TOLERANCE_SECONDES;
    }
}
