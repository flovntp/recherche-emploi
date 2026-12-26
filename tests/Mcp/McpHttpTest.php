<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Candidature\Candidature;
use App\Configuration\CoffreSecrets;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Serveur\ConstructeurServeur;
use App\Recherche\Recherche;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Le point /mcp : jeton Bearer, hôte vérifié, puis le même jeu d'outils que le stdio (initialize, tools/list, tools/call). */
final class McpHttpTest extends WebTestCase
{
    private const JETON = 'jeton-mcp-fictif-0123456789abcdef0123456789abcdef';

    private KernelBrowser $client;

    /** Requête initialize (capabilities doit partir en objet JSON, d'où le stdClass, interdit dans une constante). */
    private static function initialisation(): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'client-test', 'version' => '1.0']]];
    }

    private function demarrer(bool $avecJeton = true): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        if ($avecJeton) {
            static::getContainer()->get(CoffreSecrets::class)->enregistrer(CoffreSecrets::MCP_TOKEN, self::JETON);
        }
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /**
     * @param array<string, mixed>|null $corps
     * @param array<string, string>     $entetes entêtes serveur supplémentaires
     */
    private function appeler(string $methode, ?string $jeton, ?array $corps = null, array $entetes = []): void
    {
        $serveur = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'] + $entetes;
        if (null !== $jeton) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$jeton;
        }
        $this->client->request($methode, '/mcp', server: $serveur, content: null === $corps ? '' : json_encode($corps, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function reponseJson(): array
    {
        $donnees = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($donnees);

        return $donnees;
    }

    public function testSansJetonConfigureLeServeurRepond503AvecUnMessageClair(): void
    {
        $this->demarrer(false);

        $this->appeler('POST', self::JETON, self::initialisation());

        self::assertResponseStatusCodeSame(503);
        self::assertStringContainsString('app:mcp:generer-jeton', (string) $this->client->getResponse()->getContent());
    }

    public function testJetonAbsentOuFauxDonne401SansDetail(): void
    {
        $this->demarrer();

        foreach ([null, 'mauvais-jeton', substr(self::JETON, 0, -1), self::JETON.'x', ''] as $jeton) {
            $this->appeler('POST', $jeton, self::initialisation());

            self::assertResponseStatusCodeSame(401);
            self::assertSame('', (string) $this->client->getResponse()->getContent());
            self::assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        }
    }

    public function testUnAutreSchemaQueBearerEstRefuse(): void
    {
        $this->demarrer();

        $this->appeler('POST', null, self::initialisation(), ['HTTP_AUTHORIZATION' => 'Basic '.self::JETON]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testInitializePuisToolsListRendentLesOutilsSansAucunOutilDApplication(): void
    {
        $this->demarrer();

        $this->appeler('POST', self::JETON, self::initialisation());
        self::assertResponseIsSuccessful();
        self::assertSame(ConstructeurServeur::NOM, $this->reponseJson()['result']['serverInfo']['name']);

        $this->appeler('POST', self::JETON, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => new \stdClass()]);
        self::assertResponseIsSuccessful();
        $noms = array_column($this->reponseJson()['result']['tools'], 'name');
        sort($noms);

        self::assertSame(static::getContainer()->get(ConstructeurServeur::class)->noms(), $noms);
        self::assertCount(14, $noms);
        foreach ($noms as $nom) {
            self::assertDoesNotMatchRegularExpression('/appliquer|annuler|confirmer|supprimer|reglage|secret/i', $nom);
        }
    }

    public function testUnAppelDOutilDEcritureDeposeUneProposition(): void
    {
        $this->demarrer();

        $this->appeler('POST', self::JETON, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'proposer_recherche', 'arguments' => ['intitules' => ['Développeur PHP']]]]);

        self::assertResponseIsSuccessful();
        $resultat = $this->reponseJson()['result'];
        self::assertFalse($resultat['isError'] ?? false);
        $reponse = json_decode($resultat['content'][0]['text'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('en_attente', $reponse['etat']);
        $propositions = $this->em()->getRepository(PropositionEcriture::class)->findAll();
        self::assertCount(1, $propositions);
        self::assertSame('mcp-http', $propositions[0]->getOrigine());
        self::assertSame(0, $this->em()->getRepository(Recherche::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(Candidature::class)->count([]));
    }

    public function testUneErreurDOutilEstRendueCommeErreurSansSecret(): void
    {
        $this->demarrer();

        $this->appeler('POST', self::JETON, ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'lire_candidature', 'arguments' => ['id' => 404]]]);

        $resultat = $this->reponseJson()['result'];
        self::assertTrue($resultat['isError']);
        self::assertStringContainsString('introuvable', $resultat['content'][0]['text']);
        self::assertStringNotContainsString(self::JETON, (string) $this->client->getResponse()->getContent());
    }

    public function testUnHoteInconnuEstRefuseMemeAvecLeBonJeton(): void
    {
        $this->demarrer();

        $this->appeler('POST', self::JETON, self::initialisation(), ['HTTP_HOST' => 'pirate.example']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLocalhostEtLAdresseParDefautSontAcceptes(): void
    {
        $this->demarrer();

        foreach (['localhost', '127.0.0.1'] as $hote) {
            $this->appeler('POST', self::JETON, self::initialisation(), ['HTTP_HOST' => $hote]);

            self::assertResponseIsSuccessful();
        }
    }

    public function testSansSessionGetEtDeleteRepondentParUneErreurDeMethode(): void
    {
        $this->demarrer();

        foreach (['GET', 'DELETE'] as $methode) {
            $this->appeler($methode, self::JETON);

            self::assertContains($this->client->getResponse()->getStatusCode(), [400, 405], $methode.' sans session');
        }
    }
}
