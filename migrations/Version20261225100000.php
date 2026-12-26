<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Suivi des candidatures : candidatures, historique des échanges, et délai de relance dans les réglages. */
final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suivi des candidatures : candidature, échanges et délai de relance';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE candidature (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, entreprise VARCHAR(200) NOT NULL, intitule VARCHAR(300) NOT NULL, lien VARCHAR(500) DEFAULT NULL, source VARCHAR(100) DEFAULT NULL, date_envoi DATE DEFAULT NULL, statut VARCHAR(30) NOT NULL, relance_prevue DATE DEFAULT NULL, date_entretien DATETIME DEFAULT NULL, contact VARCHAR(200) DEFAULT NULL, localisation VARCHAR(200) DEFAULT NULL, remuneration_mensuelle INTEGER DEFAULT NULL, cv_fichier VARCHAR(300) DEFAULT NULL, notes CLOB DEFAULT NULL, cree_le DATETIME NOT NULL, maj_le DATETIME NOT NULL, offre_id INTEGER DEFAULT NULL, variante_id INTEGER DEFAULT NULL, CONSTRAINT FK_CANDIDATURE_OFFRE FOREIGN KEY (offre_id) REFERENCES offre (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_CANDIDATURE_VARIANTE FOREIGN KEY (variante_id) REFERENCES variante_cv (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX uniq_candidature_offre ON candidature (offre_id)');
        $this->addSql('CREATE INDEX idx_candidature_statut ON candidature (statut)');
        $this->addSql('CREATE INDEX idx_candidature_variante ON candidature (variante_id)');
        $this->addSql('CREATE TABLE echange_candidature (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, survenu_le DATETIME NOT NULL, texte CLOB NOT NULL, candidature_id INTEGER NOT NULL, CONSTRAINT FK_ECHANGE_CANDIDATURE FOREIGN KEY (candidature_id) REFERENCES candidature (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_echange_candidature ON echange_candidature (candidature_id)');
        $this->addSql('ALTER TABLE reglages ADD COLUMN relance_jours INTEGER DEFAULT 7 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE echange_candidature');
        $this->addSql('DROP TABLE candidature');
        $this->addSql('ALTER TABLE reglages DROP COLUMN relance_jours');
    }
}
