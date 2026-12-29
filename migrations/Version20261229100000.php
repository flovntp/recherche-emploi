<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Instructions libres du candidat, gardées avec la variante. Même SQL sur PostgreSQL et SQLite. */
final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Instructions du candidat sur la variante de CV';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE variante_cv ADD instructions TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE variante_cv DROP instructions');
    }
}
