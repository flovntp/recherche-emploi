<?php

declare(strict_types=1);

namespace App\Recherche;

use Symfony\Component\Clock\ClockInterface;

/** Pause de nuit de la veille planifiée : aucun appel à aucune source de 22 h à 7 h, heure de Paris, quel que soit le fuseau du serveur. */
class PauseDeNuit
{
    public const FUSEAU = 'Europe/Paris';
    /** Première heure de pause (22 h incluse) et première heure de reprise (7 h incluse). */
    public const DEBUT = 22;
    public const FIN = 7;

    public function __construct(private readonly ClockInterface $horloge)
    {
    }

    public function estActive(): bool
    {
        $heure = (int) $this->horloge->now()->setTimezone(new \DateTimeZone(self::FUSEAU))->format('G');

        return $heure >= self::DEBUT || $heure < self::FIN;
    }
}
