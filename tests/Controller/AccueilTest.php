<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccueilTest extends WebTestCase
{
    public function testLaRacineRedirigeVersLeTableauDeBord(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/tableau-de-bord');
    }
}
