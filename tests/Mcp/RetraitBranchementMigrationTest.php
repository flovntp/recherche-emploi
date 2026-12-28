<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Mcp\Proposition\ElementProposition;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\TypeProposition;
use DoctrineMigrations\Version20261228130000;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

/** La migration de retrait du branchement extérieur ne touche qu'à ses données, et la discussion garde les siennes. */
final class RetraitBranchementMigrationTest extends BaseMcpTestCase
{
    private function deposer(string $origine): PropositionEcriture
    {
        $element = new ElementProposition('echange.ajouter', 'Échange fictif', ['id' => 1], [['champ' => 'Texte', 'avant' => null, 'apres' => 'x']]);
        $proposition = new PropositionEcriture(TypeProposition::Echange, [$element], $origine, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em->persist($proposition);
        $this->em->flush();

        return $proposition;
    }

    private function migrer(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261228130000.php';
        $connexion = $this->em->getConnection();
        $migration = new Version20261228130000($connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }

    public function testSeulesLesDonneesDuBranchementExterieurSontNettoyees(): void
    {
        $connexion = $this->em->getConnection();
        foreach (['MCP_TOKEN', 'MISTRAL_API_KEY'] as $nom) {
            $connexion->insert('secret_enregistre', ['nom' => $nom, 'valeur' => 'v1:fictif', 'mis_a_jour_le' => '2026-12-27 09:00:00']);
        }
        foreach ([5, 6] as $etape) {
            $connexion->insert('etape_assistant', ['etape' => $etape, 'statut' => 'passee', 'erreurs' => '[]', 'mis_a_jour_le' => '2026-12-27 09:00:00']);
        }
        $exterieure = (int) $this->deposer('mcp-http')->getId();
        $discussion = (int) $this->deposer('mcp-stdio')->getId();

        $this->migrer();
        $this->em->clear();

        self::assertSame(['MISTRAL_API_KEY'], $connexion->fetchFirstColumn('SELECT nom FROM secret_enregistre'));
        self::assertSame([5], array_map(intval(...), $connexion->fetchFirstColumn('SELECT etape FROM etape_assistant')));
        $annulee = $this->em->find(PropositionEcriture::class, $exterieure);
        self::assertSame(EtatProposition::Annulee, $annulee->getEtat());
        self::assertNotNull($annulee->getTraiteLe());
        self::assertSame(EtatProposition::EnAttente, $this->em->find(PropositionEcriture::class, $discussion)->getEtat());
    }
}
