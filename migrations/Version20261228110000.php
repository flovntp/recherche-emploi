<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Donnees\SqlSelonBase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Offres mises en favori. Sur SQLite, seul le type de la date change. */
final class Version20261228110000 extends AbstractMigration
{
    use SqlSelonBase;

    public function getDescription(): string
    {
        return 'Offres mises en favori';
    }

    public function up(Schema $schema): void
    {
        $this->ajouterSql('ALTER TABLE offre ADD COLUMN favori_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre DROP COLUMN favori_le');
    }
}
