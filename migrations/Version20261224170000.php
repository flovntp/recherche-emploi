<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 2 : recherches, offres (avec liens par source), événements, réglages de la veille. */
final class Version20261224170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recherches enregistrées, offres, événements emploi et réglages de la veille';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE recherche (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, intitules CLOB NOT NULL, remote BOOLEAN NOT NULL, ville VARCHAR(200) DEFAULT NULL, rayon_km INTEGER DEFAULT NULL, active BOOLEAN NOT NULL, derniere_execution DATETIME DEFAULT NULL, dernieres_nouvelles INTEGER DEFAULT NULL, derniere_erreur CLOB DEFAULT NULL)');
        $this->addSql('CREATE TABLE offre (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, empreinte VARCHAR(40) NOT NULL, intitule VARCHAR(300) NOT NULL, entreprise VARCHAR(200) DEFAULT NULL, lieu VARCHAR(200) DEFAULT NULL, remote BOOLEAN NOT NULL, contrat VARCHAR(100) DEFAULT NULL, publiee_le DATETIME DEFAULT NULL, salaire_texte VARCHAR(200) DEFAULT NULL, salaire_min INTEGER DEFAULT NULL, salaire_max INTEGER DEFAULT NULL, description CLOB DEFAULT NULL, premiere_vue DATETIME NOT NULL, derniere_vue DATETIME NOT NULL, ecartee BOOLEAN NOT NULL, expiree BOOLEAN NOT NULL, expire_le DATETIME DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_offre_empreinte ON offre (empreinte)');
        $this->addSql('CREATE TABLE offre_source (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, source VARCHAR(30) NOT NULL, id_externe VARCHAR(200) NOT NULL, url CLOB DEFAULT NULL, derniere_vue DATETIME NOT NULL, absences INTEGER DEFAULT 0 NOT NULL, offre_id INTEGER NOT NULL, CONSTRAINT FK_OFFRE_SOURCE_OFFRE FOREIGN KEY (offre_id) REFERENCES offre (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_offre_source_offre ON offre_source (offre_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_offre_source_externe ON offre_source (source, id_externe)');
        $this->addSql('CREATE TABLE evenement (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, source VARCHAR(30) NOT NULL, id_externe VARCHAR(200) NOT NULL, titre VARCHAR(300) NOT NULL, type VARCHAR(20) NOT NULL, date DATETIME NOT NULL, lieu VARCHAR(300) DEFAULT NULL, url CLOB DEFAULT NULL, suivi BOOLEAN NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_evenement_externe ON evenement (source, id_externe)');
        $this->addSql('ALTER TABLE reglages ADD COLUMN executions_par_jour INTEGER DEFAULT 4 NOT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN ville_par_defaut VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN rayon_par_defaut_km INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN derniere_veille DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN visite_offres_reference DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE reglages ADD COLUMN visite_offres_dernier_acces DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE evenement');
        $this->addSql('DROP TABLE offre_source');
        $this->addSql('DROP TABLE offre');
        $this->addSql('DROP TABLE recherche');
        $this->addSql('ALTER TABLE reglages DROP COLUMN executions_par_jour');
        $this->addSql('ALTER TABLE reglages DROP COLUMN ville_par_defaut');
        $this->addSql('ALTER TABLE reglages DROP COLUMN rayon_par_defaut_km');
        $this->addSql('ALTER TABLE reglages DROP COLUMN derniere_veille');
        $this->addSql('ALTER TABLE reglages DROP COLUMN visite_offres_reference');
        $this->addSql('ALTER TABLE reglages DROP COLUMN visite_offres_dernier_acces');
    }
}
