<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Recherche\PlanningVeille;
use App\Reglages\Reglages;
use App\Schedule;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Scheduler\RecurringMessage;

final class PlanningVeilleTest extends TestCase
{
    private function planning(int $parJour, ?string $derniere): PlanningVeille
    {
        $stock = Montage::stockReglages();
        $stock->charger()->setExecutionsParJour($parJour);
        $stock->charger()->setDerniereVeille(null === $derniere ? null : new \DateTimeImmutable($derniere));

        return new PlanningVeille($stock);
    }

    public function testQuatreFoisParJourParDefaut(): void
    {
        self::assertSame(4, (new Reglages())->getExecutionsParJour());
        self::assertSame(21600, (new PlanningVeille(Montage::stockReglages()))->intervalleSecondes());
    }

    public function testPremiereExecutionEstDue(): void
    {
        self::assertTrue($this->planning(4, null)->estDue(new \DateTimeImmutable('2026-12-24 08:00:00')));
    }

    public function testPasDueAvantLIntervalle(): void
    {
        $planning = $this->planning(4, '2026-12-24 06:00:00');

        self::assertFalse($planning->estDue(new \DateTimeImmutable('2026-12-24 09:00:00')));
        self::assertFalse($planning->estDue(new \DateTimeImmutable('2026-12-24 11:50:00')));
    }

    public function testDueALEcheanceAvecTolerance(): void
    {
        $planning = $this->planning(4, '2026-12-24 06:00:00');

        self::assertTrue($planning->estDue(new \DateTimeImmutable('2026-12-24 11:56:00')), 'un réveil légèrement en avance ne repousse pas d\'un cycle');
        self::assertTrue($planning->estDue(new \DateTimeImmutable('2026-12-24 12:00:00')));
    }

    public function testLaFrequenceRegleeEstAppliqueeAussitot(): void
    {
        $stock = Montage::stockReglages();
        $stock->charger()->setDerniereVeille(new \DateTimeImmutable('2026-12-24 06:00:00'));
        $planning = new PlanningVeille($stock);
        $maintenant = new \DateTimeImmutable('2026-12-24 07:30:00');

        self::assertFalse($planning->estDue($maintenant));
        $stock->charger()->setExecutionsParJour(24);
        self::assertTrue($planning->estDue($maintenant));
    }

    public function testLePlanningDefaultContientLesDeuxReveils(): void
    {
        $messages = (new Schedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages();

        self::assertCount(2, $messages, 'la veille et le rappel des relances');
        self::assertContainsOnlyInstancesOf(RecurringMessage::class, $messages);
        $maintenant = new \DateTimeImmutable();
        foreach ($messages as $message) {
            $prochain = $message->getTrigger()->getNextRunDate($maintenant);
            self::assertNotNull($prochain);
            self::assertGreaterThan($maintenant, $prochain);
            self::assertLessThanOrEqual(600, $prochain->getTimestamp() - $maintenant->getTimestamp(), 'le planning se réveille toutes les 10 minutes');
        }
    }
}
