<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261230180000;
use Psr\Log\NullLogger;

/** La migration ajoute sujet à discussion_session sans perdre la session existante ni son contexte d'offre. */
final class ColonneSujetDiscussionMigrationTest extends BaseDeDonneesTestCase
{
    /** La table telle qu'elle était avant la migration (variante et empreinte déjà là), avec une session en cours. */
    private function sessionAvantMigration(): void
    {
        $connexion = $this->em->getConnection();
        $connexion->executeStatement('DROP TABLE discussion_session');
        $connexion->executeStatement('CREATE TABLE discussion_session (id INTEGER NOT NULL, session_claude VARCHAR(100) DEFAULT NULL, variante_id INT DEFAULT NULL, contexte_envoye VARCHAR(64) DEFAULT NULL, contexte_neuf BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(id))');
        $connexion->executeStatement('INSERT INTO discussion_session (id, session_claude, contexte_envoye) VALUES (1, ?, ?)', ['session-fictive-existante', str_repeat('b', 64)]);
    }

    /** @return list<string> */
    private function colonnes(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(discussion_session)'), 'name');
    }

    private function migrer(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261230180000.php';
        $connexion = $this->em->getConnection();
        $migration = new Version20261230180000($connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }

    public function testLaColonneSujetEstAjouteeSansPerdreLaSessionExistante(): void
    {
        $this->sessionAvantMigration();
        self::assertNotContains('sujet', $this->colonnes());

        $this->migrer();

        self::assertContains('sujet', $this->colonnes());
        $ligne = $this->em->getConnection()->fetchAssociative('SELECT * FROM discussion_session WHERE id = 1');
        self::assertIsArray($ligne);
        self::assertSame('session-fictive-existante', $ligne['session_claude']);
        self::assertSame(str_repeat('b', 64), $ligne['contexte_envoye']);
        self::assertNull($ligne['sujet'], 'aucun sujet pour une session existante');
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM discussion_session'));
    }

    public function testLaColonneAjouteeAccepteUnSujetDeQuaranteCaracteres(): void
    {
        $this->sessionAvantMigration();
        $this->migrer();
        $sujet = 'page:'.str_repeat('x', 35);

        $this->em->getConnection()->executeStatement('UPDATE discussion_session SET sujet = ? WHERE id = 1', [$sujet]);

        self::assertSame($sujet, $this->em->getConnection()->fetchOne('SELECT sujet FROM discussion_session WHERE id = 1'));
    }
}
