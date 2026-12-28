<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\TableSecrets;
use App\Mcp\Serveur\GenererJetonCommande;
use App\Mcp\Serveur\JetonMcp;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/** app:mcp:generer-jeton : jeton aléatoire, enregistré chiffré (préfixe v1: en base), relu par le coffre, affiché une seule fois. */
final class GenererJetonCommandeTest extends TestCase
{
    /**
     * @param array<string, ?string> $env
     *
     * @return array{CommandTester, CoffreSecrets, TableSecrets&object{valeurs: array<string, string>}}
     */
    private function monter(string $cle, array $env = []): array
    {
        $table = new class() extends TableSecrets {
            /** @var array<string, string> */
            public array $valeurs = [];

            public function __construct()
            {
            }

            public function lire(string $nom): ?string
            {
                return $this->valeurs[$nom] ?? null;
            }

            public function ecrire(string $nom, string $valeur, \DateTimeImmutable $le): void
            {
                $this->valeurs[$nom] = $valeur;
            }
        };
        $coffre = new CoffreSecrets($env, $table, new MockClock('2026-12-24 10:00:00'), new ChiffreurSecrets($cle));

        return [new CommandTester(new GenererJetonCommande(new JetonMcp($coffre), 'http://100.64.0.1')), $coffre, $table];
    }

    public function testLeJetonEstEnregistreChiffreEtRelu(): void
    {
        [$commande, $coffre, $table] = $this->monter(Montage::CLE_FICTIVE);

        $statut = $commande->execute([]);

        self::assertSame(Command::SUCCESS, $statut);
        $jeton = $coffre->lire(CoffreSecrets::MCP_TOKEN);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $jeton, '32 octets aléatoires en hexadécimal');
        self::assertStringStartsWith('v1:', $table->valeurs[CoffreSecrets::MCP_TOKEN]);
        self::assertStringNotContainsString((string) $jeton, $table->valeurs[CoffreSecrets::MCP_TOKEN]);
        $sortie = $commande->getDisplay();
        self::assertStringContainsString((string) $jeton, $sortie);
        self::assertStringContainsString('claude mcp add --transport http vntp-emploi http://100.64.0.1/mcp --header "Authorization: Bearer '.$jeton.'"', $sortie);
    }

    public function testChaqueLancementGenereUnNouveauJeton(): void
    {
        [$commande, $coffre] = $this->monter(Montage::CLE_FICTIVE);

        $commande->execute([]);
        $premier = $coffre->lire(CoffreSecrets::MCP_TOKEN);
        $commande->execute([]);

        self::assertNotSame($premier, $coffre->lire(CoffreSecrets::MCP_TOKEN));
    }

    public function testSansCleMaitresseLeMessageDErreurSecretEstAffiche(): void
    {
        [$commande, $coffre, $table] = $this->monter('');

        $statut = $commande->execute([]);

        self::assertSame(Command::FAILURE, $statut);
        self::assertStringContainsString('app:secrets:generer-cle', $commande->getDisplay());
        self::assertSame([], $table->valeurs);
        self::assertNull($coffre->lire(CoffreSecrets::MCP_TOKEN));
    }

    public function testUneVariableDEnvironnementResteAvertiePrioritaire(): void
    {
        [$commande] = $this->monter(Montage::CLE_FICTIVE, [CoffreSecrets::MCP_TOKEN => 'jeton-fictif-de-l-environnement']);

        $commande->execute([]);

        self::assertStringContainsString('PRIORITAIRE', $commande->getDisplay());
    }
}
