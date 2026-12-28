<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Notification\RaisonEchecPush;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class RaisonEchecPushTest extends TestCase
{
    private const ENDPOINT = 'https://web.push.apple.com/chemin-secret-fictif';

    public function testHoteStatutEtCodeSeulementMemeSiLeCorpsADejaEteLu(): void
    {
        $reponse = new Response(400, [], '{"reason":"BadWebPushTopic"}');
        $reponse->getBody()->getContents();

        self::assertSame('web.push.apple.com, 400, BadWebPushTopic', RaisonEchecPush::depuis(self::ENDPOINT, $reponse));
    }

    public function testUnCodeInattenduNEstPasRecopie(): void
    {
        foreach (['', 'pas du JSON '.self::ENDPOINT, json_encode(['reason' => self::ENDPOINT]), '{"reason":"'.str_repeat('a', 500).'"}'] as $corps) {
            self::assertSame('web.push.apple.com, 500', RaisonEchecPush::depuis(self::ENDPOINT, new Response(500, [], $corps)));
        }
    }

    public function testSansReponseLaRaisonResteGenerique(): void
    {
        self::assertSame('web.push.apple.com, pas de réponse (réseau)', RaisonEchecPush::depuis(self::ENDPOINT, null));
    }
}
