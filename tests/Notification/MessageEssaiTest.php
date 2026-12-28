<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Notification\MessageEssai;
use App\Notification\ResultatEnvoi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageEssaiTest extends TestCase
{
    /** @return iterable<string, array{ResultatEnvoi, string}> */
    public static function bilans(): iterable
    {
        yield 'un appareil' => [new ResultatEnvoi(1), 'Notification d\'essai envoyée à 1 appareil.'];
        yield 'plusieurs' => [new ResultatEnvoi(2), 'Notification d\'essai envoyée à 2 appareils.'];
        yield 'un échec' => [new ResultatEnvoi(0, 0, 1), 'L\'essai n\'a pas pu être remis : l\'envoi vers 1 appareil a été refusé par le service de notifications.'];
        yield 'joints et échecs' => [new ResultatEnvoi(1, 0, 2), 'Notification d\'essai envoyée à 1 appareil. Les envois vers 2 autres appareils ont été refusés par le service de notifications.'];
        yield 'joints et expirés' => [new ResultatEnvoi(2, 1), 'Notification d\'essai envoyée à 2 appareils. 1 abonnement avait expiré : réactivez les notifications sur l\'appareil concerné.'];
        yield 'seulement expirés' => [new ResultatEnvoi(0, 2), 'L\'essai n\'a été remis à aucun appareil. 2 abonnements avaient expiré : réactivez les notifications sur l\'appareil concerné.'];
    }

    #[DataProvider('bilans')]
    public function testLaPhraseSuitLeBilan(ResultatEnvoi $bilan, string $attendue): void
    {
        self::assertSame($attendue, MessageEssai::composer($bilan, null));
    }
}
