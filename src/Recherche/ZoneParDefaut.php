<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Reglages\StockReglages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Ville et rayon par défaut : Réglages d'abord, puis DEFAULT_CITY et DEFAULT_RADIUS_KM (vides par défaut). */
class ZoneParDefaut
{
    public function __construct(
        private readonly StockReglages $reglages,
        #[Autowire('%env(DEFAULT_CITY)%')] private readonly string $villeEnv,
        #[Autowire('%env(DEFAULT_RADIUS_KM)%')] private readonly string $rayonEnv,
    ) {
    }

    public function ville(): ?string
    {
        $ville = $this->villeChoisie() ?? trim($this->villeEnv);

        return '' === $ville ? null : $ville;
    }

    /** La ville choisie dans l'outil (écran Événements), sans le repli sur l'environnement. */
    public function villeChoisie(): ?string
    {
        return $this->reglages->charger()->getVilleParDefaut();
    }

    public function rayonKm(): ?int
    {
        $rayon = $this->reglages->charger()->getRayonParDefautKm();
        if (null !== $rayon) {
            return $rayon;
        }

        return ctype_digit(trim($this->rayonEnv)) && (int) $this->rayonEnv > 0 ? (int) $this->rayonEnv : null;
    }
}
