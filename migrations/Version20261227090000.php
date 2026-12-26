<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\ErreurSecret;
use App\Configuration\ReChiffreurSecrets;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\IrreversibleMigration;

/** Chiffre les secrets déjà enregistrés en clair, avec la clé maîtresse APP_CLE_SECRETS. Sans valeur à chiffrer, aucune clé n'est exigée. */
final class Version20261227090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Chiffrement des secrets enregistrés en clair (libsodium, clé APP_CLE_SECRETS)';
    }

    public function up(Schema $schema): void
    {
        // Aucun changement de schéma : le travail est fait dans postUp(), par ReChiffreurSecrets.
        $this->addSql('SELECT COUNT(*) FROM secret_enregistre');
    }

    public function postUp(Schema $schema): void
    {
        $cle = (string) ($_SERVER['APP_CLE_SECRETS'] ?? $_ENV['APP_CLE_SECRETS'] ?? getenv('APP_CLE_SECRETS') ?: '');
        try {
            (new ReChiffreurSecrets($this->connection))->chiffrerLesValeursEnClair(new ChiffreurSecrets($cle));
        } catch (ErreurSecret $e) {
            throw new \RuntimeException('Des secrets enregistrés en clair doivent être chiffrés. '.$e->getMessage().' Puis relancez la migration.', 0, $e);
        }
    }

    public function down(Schema $schema): void
    {
        throw new IrreversibleMigration('Les secrets chiffrés ne sont pas déchiffrés en revenant en arrière : saisissez-les de nouveau si besoin.');
    }
}
