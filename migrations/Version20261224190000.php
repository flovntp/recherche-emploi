<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Bibliothèque de CV : métiers (CV de base) et variantes par offre (CV adapté + lettre). */
final class Version20261224190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bibliothèque de CV : métiers et variantes par offre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE metier (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, libelle VARCHAR(200) NOT NULL, slug VARCHAR(120) NOT NULL, cree_le DATETIME NOT NULL, contenu CLOB DEFAULT NULL, cv_fichier VARCHAR(300) DEFAULT NULL, maj_le DATETIME DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_metier_slug ON metier (slug)');
        $this->addSql('CREATE TABLE variante_cv (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, contenu CLOB NOT NULL, lettre CLOB NOT NULL, langue VARCHAR(50) DEFAULT NULL, cv_fichier VARCHAR(300) NOT NULL, lettre_fichier VARCHAR(300) NOT NULL, cree_le DATETIME NOT NULL, metier_id INTEGER NOT NULL, offre_id INTEGER NOT NULL, CONSTRAINT FK_VARIANTE_METIER FOREIGN KEY (metier_id) REFERENCES metier (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_VARIANTE_OFFRE FOREIGN KEY (offre_id) REFERENCES offre (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_variante_offre ON variante_cv (offre_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_variante_metier_offre ON variante_cv (metier_id, offre_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE variante_cv');
        $this->addSql('DROP TABLE metier');
    }
}
