<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retrait du branchement d'un Claude extérieur : ses données sont nettoyées, le schéma ne change pas. Même SQL sur PostgreSQL et SQLite. */
final class Version20261228130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retrait du branchement MCP extérieur : jeton, étape 6 et propositions en attente';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM secret_enregistre WHERE nom = \'MCP_TOKEN\'');
        $this->addSql('DELETE FROM etape_assistant WHERE etape = 6');
        // Plus aucun écran ne les traite : laissées en attente, elles rempliraient la limite de propositions de la discussion.
        $this->addSql(
            'UPDATE proposition_ecriture SET etat = \'annulee\', traite_le = ? WHERE etat = \'en_attente\' AND origine = \'mcp-http\'',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
    }

    public function down(Schema $schema): void
    {
        // Les données supprimées ou annulées par up() ne peuvent pas être restaurées : rien à faire, sans échouer.
    }
}
