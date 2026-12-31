<?php

declare(strict_types=1);

namespace App\Tests\Donnees;

use App\Discussion\SessionDiscussion;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** Les vraies migrations, rejouées sur une base SQLite vide (celle de l'installation sans Docker) : elles seules créent le schéma ici. */
final class MigrationsSqliteTest extends KernelTestCase
{
    private const TABLE_VERSIONS = 'doctrine_migration_versions';

    private EntityManagerInterface $em;

    /** Démarre le noyau (base en mémoire, donc vide) et lance doctrine:migrations:migrate ; rend le code de sortie et la sortie. */
    private function migrer(): array
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $commande = new CommandTester($application->find('doctrine:migrations:migrate'));
        $code = $commande->execute([], ['interactive' => false]);

        return [$code, $commande->getDisplay()];
    }

    private function connexion(): Connection
    {
        return $this->em->getConnection();
    }

    /** @return list<string> */
    private function colonnesDe(string $table): array
    {
        return array_map(strval(...), array_column($this->connexion()->fetchAllAssociative('PRAGMA table_info("'.$table.'")'), 'name'));
    }

    /** @return list<array<string, mixed>> */
    private function lignesTableInfo(string $table): array
    {
        return $this->connexion()->fetchAllAssociative('PRAGMA table_info("'.$table.'")');
    }

    /** @return list<string> « table.colonne -> table_cible : règle » de chaque clé étrangère de la base migrée */
    private function clesEtrangeresDeLaBase(): array
    {
        $cles = [];
        foreach ($this->connexion()->createSchemaManager()->listTableNames() as $table) {
            foreach ($this->connexion()->fetchAllAssociative('PRAGMA foreign_key_list("'.$table.'")') as $cle) {
                $cles[] = $table.'.'.$cle['from'].' -> '.$cle['table'].' : '.strtoupper((string) $cle['on_delete']);
            }
        }

        return $cles;
    }

    /** @return list<string> les mêmes, telles que les entités les attendent */
    private function clesEtrangeresAttendues(): array
    {
        $schema = (new SchemaTool($this->em))->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata());
        $cles = [];
        foreach ($schema->getTables() as $table) {
            foreach ($table->getForeignKeys() as $cle) {
                $cles[] = $table->getName().'.'.implode(',', $cle->getLocalColumns()).' -> '.$cle->getForeignTableName().' : '.$cle->getOnDeleteAction()->value;
            }
        }

        return $cles;
    }

    public function testToutesLesMigrationsPassentSurUneBaseVide(): void
    {
        [$code, $sortie] = $this->migrer();

        self::assertSame(0, $code, "doctrine:migrations:migrate a échoué :\n".$sortie);
        $fichiers = glob(dirname(__DIR__, 2).'/migrations/Version*.php');
        self::assertNotEmpty($fichiers);
        self::assertSame(
            count($fichiers),
            (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM '.self::TABLE_VERSIONS),
            "une migration n'est pas enregistrée :\n".$sortie,
        );
    }

    public function testLeSchemaMigreContientTablesColonnesEtClesEtrangeresDesEntites(): void
    {
        [$code, $sortie] = $this->migrer();
        self::assertSame(0, $code, "doctrine:migrations:migrate a échoué :\n".$sortie);
        $tables = $this->connexion()->createSchemaManager()->listTableNames();

        $schema = (new SchemaTool($this->em))->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata());
        foreach ($schema->getTables() as $attendue) {
            self::assertContains($attendue->getName(), $tables, 'table absente : '.$attendue->getName());
            $presentes = $this->colonnesDe($attendue->getName());
            foreach ($attendue->getColumns() as $colonne) {
                self::assertContains($colonne->getName(), $presentes, 'colonne absente : '.$attendue->getName().'.'.$colonne->getName());
            }
        }

        $manquantes = array_diff($this->clesEtrangeresAttendues(), $this->clesEtrangeresDeLaBase());
        self::assertSame([], array_values($manquantes), 'clés étrangères (ou règle ON DELETE) manquantes');
    }

    public function testDoctrineSaitRelireLeSchemaMigre(): void
    {
        [$code, $sortie] = $this->migrer();
        self::assertSame(0, $code, "doctrine:migrations:migrate a échoué :\n".$sortie);

        // Lève une exception sur un type de colonne inconnu : doctrine:schema:validate planterait de même.
        self::assertTrue($this->connexion()->createSchemaManager()->introspectSchema()->hasTable('profil'));
    }

    public function testLesIdentifiantsGeneresSontDesIntegerPrimaryKeyAutomatiques(): void
    {
        [$code, $sortie] = $this->migrer();
        self::assertSame(0, $code, "doctrine:migrations:migrate a échoué :\n".$sortie);

        $verifiees = 0;
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if (!$meta->usesIdGenerator()) {
                continue;
            }
            $colonne = $meta->getColumnName($meta->getSingleIdentifierFieldName());
            $cles = array_filter($this->lignesTableInfo($meta->getTableName()), static fn (array $c): bool => 0 !== (int) $c['pk']);
            self::assertCount(1, $cles, $meta->getTableName().' : une seule clé primaire attendue');
            $cle = array_values($cles)[0];
            self::assertSame($colonne, $cle['name']);
            self::assertSame('INTEGER', strtoupper((string) $cle['type']), $meta->getTableName().'.'.$colonne.' doit être INTEGER PRIMARY KEY pour se remplir seul');
            ++$verifiees;
        }
        self::assertGreaterThan(0, $verifiees);
    }

    public function testDeuxSessionsEnregistreesRecoiventDeuxNumerosDifferents(): void
    {
        [$code, $sortie] = $this->migrer();
        self::assertSame(0, $code, "doctrine:migrations:migrate a échoué :\n".$sortie);

        $premiere = new SessionDiscussion();
        $seconde = new SessionDiscussion();
        $this->em->persist($premiere);
        $this->em->persist($seconde);
        $this->em->flush();

        self::assertNotNull($premiere->getId());
        self::assertNotNull($seconde->getId());
        self::assertNotSame($premiere->getId(), $seconde->getId());
        $this->em->clear();
        self::assertCount(2, $this->em->getRepository(SessionDiscussion::class)->findAll());
    }
}
