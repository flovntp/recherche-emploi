<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Recherche\PauseDeNuit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Pause de nuit : de 22 h à 7 h, heure de Paris, quel que soit le fuseau du serveur. */
final class PauseDeNuitTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> instant, fuseau du serveur, pause attendue */
    public static function instants(): iterable
    {
        yield '21 h 59 à Paris (serveur à Paris)' => ['2026-12-27 21:59:00', 'Europe/Paris', false];
        yield '22 h à Paris' => ['2026-12-27 22:00:00', 'Europe/Paris', true];
        yield '6 h 59 à Paris' => ['2026-12-27 06:59:00', 'Europe/Paris', true];
        yield '7 h à Paris' => ['2026-12-27 07:00:00', 'Europe/Paris', false];
        yield 'minuit' => ['2026-12-27 00:00:00', 'Europe/Paris', true];
        yield 'serveur en UTC : 20 h 59 UTC = 21 h 59 Paris (hiver)' => ['2026-12-27 20:59:00', 'UTC', false];
        yield 'serveur en UTC : 21 h UTC = 22 h Paris (hiver)' => ['2026-12-27 21:00:00', 'UTC', true];
        yield 'serveur en UTC : 5 h 59 UTC = 6 h 59 Paris (hiver)' => ['2026-12-27 05:59:00', 'UTC', true];
        yield 'serveur en UTC : 6 h UTC = 7 h Paris (hiver)' => ['2026-12-27 06:00:00', 'UTC', false];
        yield 'serveur en UTC, heure d\'été : 19 h 59 UTC = 21 h 59 Paris' => ['2026-07-01 19:59:00', 'UTC', false];
        yield 'serveur en UTC, heure d\'été : 20 h UTC = 22 h Paris' => ['2026-07-01 20:00:00', 'UTC', true];
        yield 'serveur à New York : 16 h = 22 h Paris (hiver)' => ['2026-12-27 16:00:00', 'America/New_York', true];
        yield 'serveur à New York : 10 h = 16 h Paris (hiver)' => ['2026-12-27 10:00:00', 'America/New_York', false];
    }

    #[DataProvider('instants')]
    public function testPauseSelonLHeureDeParis(string $instant, string $fuseau, bool $attendu): void
    {
        self::assertSame($attendu, (new PauseDeNuit(new MockClock($instant, $fuseau)))->estActive());
    }
}
