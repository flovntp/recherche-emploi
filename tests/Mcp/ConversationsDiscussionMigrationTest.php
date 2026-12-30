<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261231090000;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;

/** La migration des conversations : le fil existant devient la première conversation, générale, sans rien perdre ni supprimer. */
final class ConversationsDiscussionMigrationTest extends BaseDeDonneesTestCase
{
    private const TITRE_REPRISE = 'Discussions précédentes';

    private function connexion(): Connection
    {
        return $this->em->getConnection();
    }

    /** Les deux tables telles qu'elles étaient avant la migration, vides. */
    private function tablesAvantMigration(): void
    {
        $connexion = $this->connexion();
        $connexion->executeStatement('DROP TABLE discussion_message');
        $connexion->executeStatement('DROP TABLE discussion_session');
        $connexion->executeStatement('CREATE TABLE discussion_session (id INTEGER NOT NULL, session_claude VARCHAR(100) DEFAULT NULL, variante_id INT DEFAULT NULL, sujet VARCHAR(40) DEFAULT NULL, contexte_envoye VARCHAR(64) DEFAULT NULL, contexte_neuf BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(id))');
        $connexion->executeStatement('CREATE TABLE discussion_message (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, role VARCHAR(20) NOT NULL, texte CLOB NOT NULL, cree_le DATETIME NOT NULL, proposition_id INT DEFAULT NULL)');
    }

    private function session(?string $sujet = null, ?int $variante = null): void
    {
        $this->connexion()->executeStatement(
            'INSERT INTO discussion_session (id, session_claude, variante_id, sujet, contexte_envoye, contexte_neuf) VALUES (1, ?, ?, ?, ?, 1)',
            ['session-fictive-existante', $variante, $sujet, str_repeat('b', 64)],
        );
    }

    private function messages(int $nombre): void
    {
        for ($i = 1; $i <= $nombre; ++$i) {
            $this->connexion()->executeStatement('INSERT INTO discussion_message (role, texte, cree_le) VALUES (?, ?, ?)', ['utilisateur', 'Message '.$i.' de Camille', '2026-12-2'.$i.' 10:00:00']);
        }
    }

    private function migrer(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261231090000.php';
        $connexion = $this->connexion();
        $migration = new Version20261231090000($connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }

    /** @return array<string, mixed> */
    private function ligneSession(int $id = 1): array
    {
        $ligne = $this->connexion()->fetchAssociative('SELECT * FROM discussion_session WHERE id = ?', [$id]);
        self::assertIsArray($ligne);

        return $ligne;
    }

    /** @return array<string, array<string, mixed>> les colonnes de la table, par nom */
    private function colonnes(string $table): array
    {
        $colonnes = [];
        foreach ($this->connexion()->fetchAllAssociative('PRAGMA table_info('.$table.')') as $colonne) {
            $colonnes[(string) $colonne['name']] = $colonne;
        }

        return $colonnes;
    }

    public function testLesColonnesEtLIndexSontAjoutes(): void
    {
        $this->tablesAvantMigration();

        $this->migrer();

        $session = $this->colonnes('discussion_session');
        self::assertSame('VARCHAR(200)', $session['titre']['type']);
        self::assertSame(0, (int) $session['titre']['notnull']);
        self::assertSame('INT', $session['rang']['type']);
        self::assertSame(1, (int) $session['rang']['notnull']);
        self::assertSame('0', (string) $session['rang']['dflt_value']);
        self::assertArrayHasKey('conversation_id', $this->colonnes('discussion_message'));
        $index = array_column($this->connexion()->fetchAllAssociative('PRAGMA index_list(discussion_message)'), 'name');
        self::assertContains('idx_discussion_message_conversation', $index);
    }

    public function testLeFilExistantDevientLaPremiereConversationGeneraleAvecSaSession(): void
    {
        $this->tablesAvantMigration();
        $this->session();
        $this->messages(2);

        $this->migrer();

        $ligne = $this->ligneSession();
        self::assertSame(self::TITRE_REPRISE, $ligne['titre']);
        self::assertSame(1, (int) $ligne['rang']);
        self::assertSame('session-fictive-existante', $ligne['session_claude']);
        self::assertSame(str_repeat('b', 64), $ligne['contexte_envoye']);
        self::assertNull($ligne['sujet']);
        self::assertNull($ligne['variante_id']);
        self::assertSame(0, (int) $ligne['contexte_neuf']);
        self::assertSame(1, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_session'));
        self::assertSame([1, 1], array_map('intval', $this->connexion()->fetchFirstColumn('SELECT conversation_id FROM discussion_message ORDER BY id')));
    }

    /** @return iterable<string, array{?string, ?int}> */
    public static function sessionsAvecContexte(): iterable
    {
        yield 'un sujet d\'offre' => ['offre:12', null];
        yield 'une page' => ['page:profil', null];
        yield 'un CV adapté' => [null, 3];
        yield 'un CV adapté et son offre' => ['offre:12', 3];
    }

    #[DataProvider('sessionsAvecContexte')]
    public function testUneSessionQuiPortaitUnSujetOuUnCvAdapteDevientGenerale(?string $sujet, ?int $variante): void
    {
        $this->tablesAvantMigration();
        $this->session($sujet, $variante);
        $this->messages(1);

        $this->migrer();

        $ligne = $this->ligneSession();
        self::assertNull($ligne['sujet']);
        self::assertNull($ligne['variante_id']);
        self::assertSame(0, (int) $ligne['contexte_neuf']);
        self::assertSame('session-fictive-existante', $ligne['session_claude'], 'la session de Claude est gardée');
    }

    public function testDesMessagesSansSessionCreentLaConversationUn(): void
    {
        $this->tablesAvantMigration();
        $this->messages(3);

        $this->migrer();

        $ligne = $this->ligneSession();
        self::assertSame(self::TITRE_REPRISE, $ligne['titre']);
        self::assertSame(1, (int) $ligne['rang']);
        self::assertNull($ligne['session_claude']);
        self::assertSame(3, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_message WHERE conversation_id = 1'));
    }

    public function testUneBaseVideNeCreeAucuneConversation(): void
    {
        $this->tablesAvantMigration();

        $this->migrer();

        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_session'));
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_message'));
    }

    public function testUneSessionSansMessageResteSansTitre(): void
    {
        $this->tablesAvantMigration();
        $this->session('page:profil');

        $this->migrer();

        $ligne = $this->ligneSession();
        self::assertNull($ligne['titre'], 'rien à titrer sans message');
        self::assertSame(1, (int) $ligne['rang']);
        self::assertSame(1, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_session'));
    }

    public function testRienNEstSupprimeEtLAncienCodeEcritEncoreSansConversation(): void
    {
        $this->tablesAvantMigration();
        $this->session();
        $this->messages(2);

        $this->migrer();

        $this->connexion()->executeStatement('INSERT INTO discussion_message (role, texte, cree_le) VALUES (?, ?, ?)', ['assistant', 'Écrit par l\'ancien code', '2026-12-30 10:00:00']);
        $this->connexion()->executeStatement('UPDATE discussion_session SET session_claude = ? WHERE id = 1', ['session-ancien-code']);
        self::assertSame(3, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_message'));
        self::assertNull($this->connexion()->fetchOne('SELECT conversation_id FROM discussion_message WHERE id = 3'));
        foreach (['id', 'session_claude', 'variante_id', 'sujet', 'contexte_envoye', 'contexte_neuf'] as $colonne) {
            self::assertArrayHasKey($colonne, $this->colonnes('discussion_session'));
        }
    }

    public function testUneNouvelleConversationRecoitUnNumeroEtUnRangParDefaut(): void
    {
        $this->tablesAvantMigration();
        $this->session();
        $this->messages(1);
        $this->migrer();

        $this->connexion()->executeStatement('INSERT INTO discussion_session (contexte_neuf) VALUES (0)');

        $nouvelle = (int) $this->connexion()->lastInsertId();
        self::assertGreaterThan(1, $nouvelle, 'le numéro 1 est pris par la conversation reprise');
        self::assertSame(0, (int) $this->ligneSession($nouvelle)['rang']);
    }

    public function testSupprimerUneConversationSupprimeSesMessages(): void
    {
        $this->tablesAvantMigration();
        $this->session();
        $this->messages(2);
        $this->migrer();
        $this->connexion()->executeStatement('PRAGMA foreign_keys = ON');

        $this->connexion()->executeStatement('DELETE FROM discussion_session WHERE id = 1');

        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM discussion_message'));
    }
}
