<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Discussion avec l'IA : fil de messages (texte déjà masqué) et session de Claude à reprendre (dates sans fuseau, comme le reste de la base). */
final class Version20261229090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussion avec l\'IA : messages et session';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE discussion_message (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, role VARCHAR(20) NOT NULL, texte CLOB NOT NULL, cree_le DATETIME NOT NULL, proposition_id INTEGER DEFAULT NULL)');
        $this->addSql('CREATE TABLE discussion_session (id INTEGER NOT NULL, session_claude VARCHAR(100) DEFAULT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE discussion_message');
        $this->addSql('DROP TABLE discussion_session');
    }
}
