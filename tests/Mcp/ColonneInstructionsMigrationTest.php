<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261229100000;
use Psr\Log\NullLogger;

/** La migration ajoute variante_cv.instructions (TEXT, nulle) sans perdre une variante existante. */
final class ColonneInstructionsMigrationTest extends BaseDeDonneesTestCase
{
    /** Une variante enregistrée, puis la colonne retirée : la base telle qu'elle était avant la migration. */
    private function varianteAvantMigration(): int
    {
        $metier = new Metier('Architecte IA', 'architecte-ia', new \DateTimeImmutable('2026-12-20'));
        $offre = new Offre('empreinte-1', 'Architecte IA', new \DateTimeImmutable('2026-12-20'));
        $offre->completerAvec(self::brute('remotive', '1', 'Architecte IA', 'Globex Exemple'));
        $variante = new VarianteCv($metier, $offre, new \DateTimeImmutable('2026-12-21'));
        foreach ([$metier, $offre, $variante] as $entite) {
            $this->em->persist($entite);
        }
        $this->em->flush();
        $this->em->getConnection()->executeStatement('ALTER TABLE variante_cv DROP COLUMN instructions');

        return (int) $variante->getId();
    }

    /** @return list<string> */
    private function colonnes(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(variante_cv)'), 'name');
    }

    private function migrer(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261229100000.php';
        $connexion = $this->em->getConnection();
        $migration = new Version20261229100000($connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }

    public function testLaColonneInstructionsEstAjouteeSansPerdreLaVarianteExistante(): void
    {
        $id = $this->varianteAvantMigration();
        self::assertNotContains('instructions', $this->colonnes());

        $this->migrer();

        self::assertContains('instructions', $this->colonnes());
        $ligne = $this->em->getConnection()->fetchAssociative('SELECT id, instructions FROM variante_cv WHERE id = ?', [$id]);
        self::assertIsArray($ligne);
        self::assertNull($ligne['instructions']);
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM variante_cv'));
    }

    public function testLaColonneAjouteeAccepteDesInstructions(): void
    {
        $id = $this->varianteAvantMigration();
        $this->migrer();

        $this->em->getConnection()->executeStatement('UPDATE variante_cv SET instructions = ? WHERE id = ?', ['Insister sur Symfony.', $id]);

        self::assertSame('Insister sur Symfony.', $this->em->getConnection()->fetchOne('SELECT instructions FROM variante_cv WHERE id = ?', [$id]));
    }
}
