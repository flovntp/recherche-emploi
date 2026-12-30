<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Le sujet de la discussion quand ce n'est pas un CV adapté : offre, candidature ou page. Même SQL sur PostgreSQL et SQLite. */
final class Version20261230180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussion à propos d\'une page';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discussion_session ADD sujet VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discussion_session DROP COLUMN sujet');
    }
}
