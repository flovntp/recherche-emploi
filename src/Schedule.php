<?php

declare(strict_types=1);

namespace App;

use App\Notification\RappelerRelances;
use App\Recherche\LancerVeille;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Planning « default », consommé par `php bin/console messenger:consume scheduler_default`.
 * Il se réveille toutes les 10 minutes ; la fréquence réglée en base (4 fois par jour par défaut)
 * est appliquée par PlanningVeille. Le rappel des relances choisit lui-même son heure (voir son handler).
 */
#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    public const PERIODE_REVEIL = '10 minutes';

    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            ->stateful($this->cache) // les échéances manquées sont rattrapées
            ->processOnlyLastMissedRun(true) // une seule exécution de rattrapage
            ->add(RecurringMessage::every(self::PERIODE_REVEIL, new LancerVeille()))
            ->add(RecurringMessage::every(self::PERIODE_REVEIL, new RappelerRelances()));
    }
}
