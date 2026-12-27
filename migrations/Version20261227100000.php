<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal des appels aux sources à quota (compteur mensuel Adzuna, dernier appel par critère)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE appel_source (
                source VARCHAR(50) NOT NULL,
                cle VARCHAR(80) NOT NULL,
                appels INT DEFAULT 0 NOT NULL,
                dernier_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY (source, cle)
            )
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS appel_source CASCADE');
    }
}
