<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Recherche\LancerVeille;
use App\Recherche\LancerVeilleHandler;
use App\Recherche\LanceurVeille;
use App\Recherche\PauseDeNuit;
use App\Recherche\PlanningVeille;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Le réveil de 10 minutes ne lance rien la nuit, même si la veille est due. */
final class LancerVeilleHandlerTest extends TestCase
{
    private function handler(string $heureDeParis, int $appelsAttendus): LancerVeilleHandler
    {
        $horloge = new MockClock($heureDeParis, 'Europe/Paris');
        $planning = $this->createStub(PlanningVeille::class);
        $planning->method('estDue')->willReturn(true);
        $lanceur = $this->createMock(LanceurVeille::class);
        $lanceur->expects(self::exactly($appelsAttendus))->method('lancer')->willReturn(['nouvelles' => 0, 'erreurs' => [], 'expirees' => 0, 'recherches' => 0]);

        return new LancerVeilleHandler($planning, $lanceur, $horloge, new PauseDeNuit($horloge));
    }

    public function testNeLanceRienPendantLaPauseDeNuit(): void
    {
        ($this->handler('2026-12-27 23:30:00', 0))(new LancerVeille());
    }

    public function testLanceLaVeilleDueEnJournee(): void
    {
        ($this->handler('2026-12-27 07:00:00', 1))(new LancerVeille());
    }
}
