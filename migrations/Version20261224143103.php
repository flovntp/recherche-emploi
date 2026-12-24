<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261224143103 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE profil (id INTEGER NOT NULL, nom_complet VARCHAR(200) DEFAULT NULL, titre VARCHAR(200) DEFAULT NULL, email VARCHAR(200) DEFAULT NULL, telephone VARCHAR(50) DEFAULT NULL, ville VARCHAR(200) DEFAULT NULL, resume CLOB DEFAULT NULL, competences CLOB NOT NULL, formations CLOB NOT NULL, langues CLOB NOT NULL, liens CLOB NOT NULL, cv_fichier VARCHAR(255) DEFAULT NULL, cv_texte CLOB DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE profil_experience (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, poste VARCHAR(200) DEFAULT NULL, entreprise VARCHAR(200) DEFAULT NULL, debut VARCHAR(50) DEFAULT NULL, fin VARCHAR(50) DEFAULT NULL, perimetre CLOB DEFAULT NULL, resultats CLOB NOT NULL, technologies CLOB NOT NULL, profil_id INTEGER NOT NULL, CONSTRAINT FK_3E569AFD275ED078 FOREIGN KEY (profil_id) REFERENCES profil (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_3E569AFD275ED078 ON profil_experience (profil_id)');
        $this->addSql('CREATE TABLE profil_question (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, champ VARCHAR(50) NOT NULL, texte CLOB NOT NULL, statut VARCHAR(20) NOT NULL, reponse CLOB DEFAULT NULL, position INTEGER NOT NULL, profil_id INTEGER NOT NULL, experience_id INTEGER DEFAULT NULL, CONSTRAINT FK_AA1E3CE3275ED078 FOREIGN KEY (profil_id) REFERENCES profil (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_AA1E3CE346E90E27 FOREIGN KEY (experience_id) REFERENCES profil_experience (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_AA1E3CE3275ED078 ON profil_question (profil_id)');
        $this->addSql('CREATE INDEX IDX_AA1E3CE346E90E27 ON profil_question (experience_id)');
        $this->addSql('CREATE TABLE reglages (id INTEGER NOT NULL, fournisseur_actif VARCHAR(50) DEFAULT NULL, parametres_ia CLOB NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE profil');
        $this->addSql('DROP TABLE profil_experience');
        $this->addSql('DROP TABLE profil_question');
        $this->addSql('DROP TABLE reglages');
    }
}
