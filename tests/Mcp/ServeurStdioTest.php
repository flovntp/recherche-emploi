<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Mcp\ContexteMcp;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Serveur\ConstructeurServeur;
use App\Recherche\Recherche;
use Mcp\Server\Transport\StdioTransport;

/** Le serveur que la discussion lance en stdio : initialize, tools/list et tools/call, sur des flux de test. */
final class ServeurStdioTest extends BaseMcpTestCase
{
    /**
     * @param list<array<string, mixed>> $messages
     *
     * @return array<int|string, array<string, mixed>> les réponses, par identifiant de requête
     */
    private function echanger(array $messages): array
    {
        $entree = fopen('php://memory', 'r+');
        foreach ($messages as $message) {
            fwrite($entree, json_encode(['jsonrpc' => '2.0'] + $message, \JSON_THROW_ON_ERROR)."\n");
        }
        rewind($entree);
        // Un fichier et non la mémoire : le serveur ferme ses flux en s'arrêtant.
        $fichier = (string) tempnam(sys_get_temp_dir(), 'vntp-stdio-');
        try {
            $this->service(ConstructeurServeur::class)->construire()->run(new StdioTransport($entree, fopen($fichier, 'w')));
            $reponses = [];
            foreach (file($fichier, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) as $ligne) {
                $reponse = $this->json($ligne);
                $reponses[$reponse['id']] = $reponse;
            }

            return $reponses;
        } finally {
            unlink($fichier);
        }
    }

    public function testLeServeurListeSesOutilsEtUneEcritureResteUneProposition(): void
    {
        $reponses = $this->echanger([
            ['id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'client-test', 'version' => '1.0']]],
            ['method' => 'notifications/initialized'],
            ['id' => 2, 'method' => 'tools/list', 'params' => new \stdClass()],
            ['id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'proposer_recherche', 'arguments' => ['intitules' => ['Développeur PHP']]]],
        ]);

        self::assertSame(ConstructeurServeur::NOM, $reponses[1]['result']['serverInfo']['name']);
        $noms = array_column($reponses[2]['result']['tools'], 'name');
        sort($noms);
        self::assertSame($this->service(ConstructeurServeur::class)->noms(), $noms);
        self::assertFalse($reponses[3]['result']['isError'] ?? false);
        $propositions = $this->em->getRepository(PropositionEcriture::class)->findAll();
        self::assertCount(1, $propositions);
        self::assertSame(ContexteMcp::ORIGINE_STDIO, $propositions[0]->getOrigine());
        self::assertSame(0, $this->em->getRepository(Recherche::class)->count([]));
    }
}
