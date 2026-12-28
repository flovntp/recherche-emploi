<?php

declare(strict_types=1);

namespace App\Recherche;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class LancerVeilleHandler
{
    public function __construct(
        private readonly PlanningVeille $planning,
        private readonly LanceurVeille $lanceur,
        private readonly ClockInterface $horloge,
        private readonly PauseDeNuit $pause,
    ) {
    }

    /** Le réveil de 10 minutes ne lance rien pendant la pause de nuit ; la veille due reprend au premier réveil du matin. */
    public function __invoke(LancerVeille $message): void
    {
        if (!$this->pause->estActive() && $this->planning->estDue($this->horloge->now())) {
            $this->lanceur->lancer();
        }
    }
}
