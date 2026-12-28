<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Configuration\CoffreSecrets;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Base des écrans liés à /mcp : navigateur, base en mémoire, aucun jeton d'environnement sauf demande, appels /mcp fictifs. */
abstract class BaseEcranMcpTestCase extends WebTestCase
{
    protected const JETON = 'jeton-mcp-fictif-0123456789abcdef0123456789abcdef';

    protected KernelBrowser $client;

    protected function demarrer(string $jetonEnvironnement = ''): void
    {
        $_ENV[CoffreSecrets::MCP_TOKEN] = $_SERVER[CoffreSecrets::MCP_TOKEN] = $jetonEnvironnement;
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = $this->em();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    protected function tearDown(): void
    {
        unset($_ENV[CoffreSecrets::MCP_TOKEN], $_SERVER[CoffreSecrets::MCP_TOKEN]);
        parent::tearDown();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    protected function coffre(): CoffreSecrets
    {
        return static::getContainer()->get(CoffreSecrets::class);
    }

    /**
     * Appelle un outil par HTTP, comme un Claude branché de l'extérieur.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> la réponse de l'outil
     */
    protected function appelerOutil(string $outil, array $arguments, string $jeton = self::JETON): array
    {
        $appel = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $outil, 'arguments' => $arguments]];
        $serveur = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer '.$jeton];
        $this->client->request('POST', '/mcp', server: $serveur, content: json_encode($appel, \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $resultat = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR)['result'];
        self::assertFalse($resultat['isError'] ?? false, $resultat['content'][0]['text']);

        return json_decode($resultat['content'][0]['text'], true, 512, \JSON_THROW_ON_ERROR);
    }

    protected function contenu(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }
}
