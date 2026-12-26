<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Serveur MCP : propositions d'écriture en attente de confirmation dans l'appli (dates sans fuseau, comme le reste de la base). */
final class Version20261228090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Serveur MCP : propositions d\'écriture';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE proposition_ecriture (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, type VARCHAR(40) NOT NULL, elements CLOB NOT NULL, etat VARCHAR(20) NOT NULL, cree_le DATETIME NOT NULL, traite_le DATETIME DEFAULT NULL, origine VARCHAR(20) NOT NULL)');
        $this->addSql('CREATE INDEX idx_proposition_etat ON proposition_ecriture (etat)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE proposition_ecriture');
    }
}
