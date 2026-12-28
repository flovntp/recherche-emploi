<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Notification\EndpointPush;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Seuls les services push connus sont acceptés comme endpoint (sinon le serveur serait poussé vers n'importe quelle adresse). */
final class EndpointPushTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function acceptes(): iterable
    {
        yield 'Chrome / Android' => ['https://fcm.googleapis.com/fcm/send/abc123'];
        yield 'Firefox' => ['https://updates.push.services.mozilla.com/wpush/v2/abc123'];
        yield 'Safari / iOS' => ['https://web.push.apple.com/QAbc123'];
        yield 'sous-domaine push.apple.com' => ['https://api.sandbox.push.apple.com/3/device/abc'];
        yield 'Edge' => ['https://par01p.notify.windows.com/w/?token=abc'];
        yield 'majuscules dans l\'hôte' => ['https://FCM.googleapis.com/fcm/send/abc'];
        yield 'port 443 explicite' => ['https://fcm.googleapis.com:443/fcm/send/abc'];
    }

    #[DataProvider('acceptes')]
    public function testAccepteLesServicesConnus(string $endpoint): void
    {
        self::assertTrue(EndpointPush::estAutorise($endpoint));
    }

    /** @return iterable<string, array{string}> */
    public static function refuses(): iterable
    {
        yield 'adresse quelconque' => ['https://exemple.invalid/push'];
        yield 'hôte piège (préfixe connu)' => ['https://fcm.googleapis.com.exemple.invalid/fcm/send/abc'];
        yield 'hôte piège (sous-domaine d\'un faux)' => ['https://web.push.apple.com.exemple.invalid/abc'];
        yield 'suffixe sans point' => ['https://evilpush.apple.com/abc'];
        yield 'identifiants dans l\'adresse' => ['https://fcm.googleapis.com@exemple.invalid/abc'];
        yield 'identifiants avec hôte connu après' => ['https://exemple.invalid@fcm.googleapis.com/abc'];
        yield 'http en clair' => ['http://fcm.googleapis.com/fcm/send/abc'];
        yield 'port inhabituel' => ['https://fcm.googleapis.com:8443/fcm/send/abc'];
        yield 'réseau local' => ['https://127.0.0.1/push'];
        yield 'sans schéma' => ['fcm.googleapis.com/fcm/send/abc'];
        yield 'schéma exotique' => ['file://fcm.googleapis.com/etc/passwd'];
        yield 'vide' => [''];
        yield 'trop long' => ['https://fcm.googleapis.com/'.str_repeat('a', 500)];
    }

    #[DataProvider('refuses')]
    public function testRefuseTout(string $endpoint): void
    {
        self::assertFalse(EndpointPush::estAutorise($endpoint));
    }
}
