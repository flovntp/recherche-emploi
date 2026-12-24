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
    ) {
    }

    public function __invoke(LancerVeille $message): void
    {
        if ($this->planning->estDue($this->horloge->now())) {
            $this->lanceur->lancer();
        }
    }
}
