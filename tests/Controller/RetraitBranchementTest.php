<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Plus aucun branchement d'un Claude extérieur ; le HTTPS d'origine reste rendu derrière le relais. */
final class RetraitBranchementTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    /** @return iterable<string, array{string, string}> */
    public static function adressesRetirees(): iterable
    {
        yield 'étape 6' => ['GET', '/assistant/etape/6'];
        yield 'point MCP en GET' => ['GET', '/mcp'];
        yield 'point MCP en POST' => ['POST', '/mcp'];
        yield 'écran des propositions' => ['GET', '/propositions'];
    }

    #[DataProvider('adressesRetirees')]
    public function testLAdresseRetireeRepond404(string $methode, string $adresse): void
    {
        $this->client->request($methode, $adresse);

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeMenuNeProposePlusAConfirmer(): void
    {
        $menu = $this->client->request('GET', '/profil')->filter('nav.nav');

        self::assertCount(1, $menu);
        self::assertStringNotContainsString('À confirmer', $menu->text());
        self::assertCount(0, $menu->filter('a[href="/propositions"]'));
    }

    public function testDerriereLeRelaisLaRequeteRetrouveSonHttps(): void
    {
        $this->client->request('GET', '/profil', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

        self::assertSame('https://localhost', $this->client->getRequest()->getSchemeAndHttpHost());
    }
}
