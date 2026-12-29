<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261229110000;
use Psr\Log\NullLogger;

/** La migration ajoute variante_id et contexte_envoye à discussion_session sans perdre la session existante. */
final class ColonnesContexteDiscussionMigrationTest extends BaseDeDonneesTestCase
{
    /** La table telle qu'elle était avant la migration, avec une session de Claude en cours. */
    private function sessionAvantMigration(): void
    {
        $connexion = $this->em->getConnection();
        $connexion->executeStatement('DROP TABLE discussion_session');
        $connexion->executeStatement('CREATE TABLE discussion_session (id INTEGER NOT NULL, session_claude VARCHAR(100) DEFAULT NULL, PRIMARY KEY(id))');
        $connexion->executeStatement('INSERT INTO discussion_session (id, session_claude) VALUES (1, ?)', ['session-fictive-existante']);
    }

    /** @return list<string> */
    private function colonnes(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(discussion_session)'), 'name');
    }

    private function migrer(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261229110000.php';
        $connexion = $this->em->getConnection();
        $migration = new Version20261229110000($connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }

    private function variante(): VarianteCv
    {
        $metier = new Metier('Architecte IA', 'architecte-ia', new \DateTimeImmutable('2026-12-20'));
        $offre = new Offre('empreinte-1', 'Architecte IA', new \DateTimeImmutable('2026-12-20'));
        $offre->completerAvec(self::brute('remotive', '1', 'Architecte IA', 'Globex Exemple'));
        $variante = new VarianteCv($metier, $offre, new \DateTimeImmutable('2026-12-21'));
        foreach ([$metier, $offre, $variante] as $entite) {
            $this->em->persist($entite);
        }
        $this->em->flush();

        return $variante;
    }

    public function testLesDeuxColonnesSontAjouteesSansPerdreLaSessionExistante(): void
    {
        $this->sessionAvantMigration();
        self::assertNotContains('variante_id', $this->colonnes());

        $this->migrer();

        self::assertContains('variante_id', $this->colonnes());
        self::assertContains('contexte_envoye', $this->colonnes());
        $ligne = $this->em->getConnection()->fetchAssociative('SELECT * FROM discussion_session WHERE id = 1');
        self::assertIsArray($ligne);
        self::assertSame('session-fictive-existante', $ligne['session_claude']);
        self::assertNull($ligne['variante_id']);
        self::assertNull($ligne['contexte_envoye']);
        self::assertSame(0, (int) $ligne['contexte_neuf'], 'aucun contexte neuf pour une session existante');
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM discussion_session'));
    }

    public function testLesColonnesAjouteesAcceptentUnContexte(): void
    {
        $this->sessionAvantMigration();
        $this->migrer();
        $variante = $this->variante();

        $this->em->getConnection()->executeStatement('UPDATE discussion_session SET variante_id = ?, contexte_envoye = ? WHERE id = 1', [$variante->getId(), str_repeat('a', 64)]);

        $ligne = $this->em->getConnection()->fetchAssociative('SELECT variante_id, contexte_envoye FROM discussion_session WHERE id = 1');
        self::assertSame((int) $variante->getId(), (int) $ligne['variante_id']);
        self::assertSame(str_repeat('a', 64), $ligne['contexte_envoye']);
    }

    public function testSupprimerLaVarianteMetLeContexteANull(): void
    {
        $this->sessionAvantMigration();
        $this->migrer();
        $variante = $this->variante();
        $connexion = $this->em->getConnection();
        $connexion->executeStatement('UPDATE discussion_session SET variante_id = ? WHERE id = 1', [$variante->getId()]);
        $connexion->executeStatement('PRAGMA foreign_keys = ON');

        $connexion->executeStatement('DELETE FROM variante_cv WHERE id = ?', [$variante->getId()]);

        self::assertNull($connexion->fetchOne('SELECT variante_id FROM discussion_session WHERE id = 1'));
        self::assertSame('session-fictive-existante', $connexion->fetchOne('SELECT session_claude FROM discussion_session WHERE id = 1'));
    }
}
