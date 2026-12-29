<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** L'offre dont parle la discussion. La clé étrangère est écrite sur la colonne : même SQL sur PostgreSQL et SQLite. */
final class Version20261229110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussion à propos d\'une offre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discussion_session ADD variante_id INT DEFAULT NULL REFERENCES variante_cv (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE discussion_session ADD contexte_envoye VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE discussion_session ADD contexte_neuf BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('CREATE INDEX idx_discussion_session_variante ON discussion_session (variante_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_discussion_session_variante');
        foreach (['contexte_neuf', 'contexte_envoye', 'variante_id'] as $colonne) {
            $this->addSql('ALTER TABLE discussion_session DROP COLUMN '.$colonne);
        }
    }
}
