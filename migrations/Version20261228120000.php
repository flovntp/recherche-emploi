<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Rappel des relances : case des réglages et jour du dernier rappel. Même SQL sur PostgreSQL et SQLite. */
final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rappel du matin des relances à faire';
    }

    public function up(Schema $schema): void
    {
        // '1' entre guillemets : accepté comme booléen vrai par PostgreSQL comme par SQLite.
        $this->addSql('ALTER TABLE reglages ADD COLUMN rappel_relances BOOLEAN DEFAULT \'1\' NOT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN dernier_rappel_relances DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reglages DROP COLUMN rappel_relances');
        $this->addSql('ALTER TABLE reglages DROP COLUMN dernier_rappel_relances');
    }
}
