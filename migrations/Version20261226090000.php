<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Assistant de première connexion : état des étapes et secrets saisis dans l'interface. */
final class Version20261226090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Assistant de première connexion : étapes et secrets enregistrés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE etape_assistant (etape INTEGER NOT NULL, statut VARCHAR(20) NOT NULL, detail CLOB DEFAULT NULL, erreurs CLOB NOT NULL, mis_a_jour_le DATETIME NOT NULL, PRIMARY KEY (etape))');
        $this->addSql('CREATE TABLE secret_enregistre (nom VARCHAR(60) NOT NULL, valeur CLOB NOT NULL, mis_a_jour_le DATETIME NOT NULL, PRIMARY KEY (nom))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE secret_enregistre');
        $this->addSql('DROP TABLE etape_assistant');
    }
}
