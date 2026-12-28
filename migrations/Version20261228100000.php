<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Devise du salaire d'une offre et source qui l'a donné. Même SQL sur PostgreSQL et SQLite. */
final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Devise du salaire d\'une offre et source qui l\'a donné';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre ADD COLUMN salaire_devise VARCHAR(3) DEFAULT NULL');
        $this->addSql('ALTER TABLE offre ADD COLUMN salaire_origine VARCHAR(231) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre DROP COLUMN salaire_origine');
        $this->addSql('ALTER TABLE offre DROP COLUMN salaire_devise');
    }
}
