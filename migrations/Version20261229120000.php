<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** La lettre retouchée à la main. Les lettres déjà en base sont marquées : faute de le savoir, on demandera confirmation. */
final class Version20261229120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lettre retouchée à la main';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE variante_cv ADD lettre_retouchee BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE variante_cv SET lettre_retouchee = true WHERE lettre <> \'\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE variante_cv DROP COLUMN lettre_retouchee');
    }
}
