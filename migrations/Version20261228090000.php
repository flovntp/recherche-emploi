<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Résumé de l'offre rédigé pour le profil, et texte complet de l'annonce dont il est tiré. Même SQL sur PostgreSQL et SQLite. */
final class Version20261228090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Résumé de l\'offre pour le profil et texte complet de l\'annonce';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE analyse_concordance ADD COLUMN resume TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE offre ADD COLUMN texte_complet TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre DROP COLUMN texte_complet');
        $this->addSql('ALTER TABLE analyse_concordance DROP COLUMN resume');
    }
}
