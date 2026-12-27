<?php

declare(strict_types=1);

namespace App\Tests\Donnees;

use App\Donnees\ConfigurationInstance;
use PHPUnit\Framework\TestCase;

final class ConfigurationInstanceTest extends TestCase
{
    private const NOMS = ['DATA_DIR', 'APP_SECRET', 'APP_CLE_SECRETS'];

    /** @var array<string, array{serveur: mixed, env: mixed, getenv: string|false}> */
    private array $sauvegarde = [];
    private string $dossier = '';

    protected function setUp(): void
    {
        foreach (self::NOMS as $nom) {
            $this->sauvegarde[$nom] = [
                'serveur' => $_SERVER[$nom] ?? null,
                'env' => $_ENV[$nom] ?? null,
                'getenv' => getenv($nom),
            ];
            unset($_SERVER[$nom], $_ENV[$nom]);
            putenv($nom);
        }
        $this->dossier = sys_get_temp_dir().'/instance-conf-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        foreach (self::NOMS as $nom) {
            $avant = $this->sauvegarde[$nom];
            null === $avant['serveur'] ? $this->retirer($_SERVER, $nom) : $_SERVER[$nom] = $avant['serveur'];
            null === $avant['env'] ? $this->retirer($_ENV, $nom) : $_ENV[$nom] = $avant['env'];
            putenv(false === $avant['getenv'] ? $nom : $nom.'='.$avant['getenv']);
        }
        @unlink($this->dossier.'/'.ConfigurationInstance::FICHIER);
        @rmdir($this->dossier);
    }

    /** @param array<string, mixed> $tableau */
    private function retirer(array &$tableau, string $nom): void
    {
        unset($tableau[$nom]);
    }

    private function ecrireFichier(string $contenu): void
    {
        file_put_contents($this->dossier.'/'.ConfigurationInstance::FICHIER, $contenu);
    }

    public function testLireGardeLesDeuxSecretsConnus(): void
    {
        self::assertSame(
            ['APP_SECRET' => 'a1', 'APP_CLE_SECRETS' => 'b2'],
            ConfigurationInstance::lire("APP_SECRET=a1\nAPP_CLE_SECRETS=b2\n"),
        );
    }

    public function testLireIgnoreLesAutresNoms(): void
    {
        self::assertSame(['APP_SECRET' => 'a1'], ConfigurationInstance::lire("DATABASE_URL=sqlite:///x\nAPP_SECRET=a1"));
    }

    public function testLireIgnoreLignesVidesSansEgalEtValeursVides(): void
    {
        self::assertSame([], ConfigurationInstance::lire("\n\nAPP_SECRET\nAPP_SECRET=\nAPP_CLE_SECRETS=\n"));
    }

    public function testLireAccepteLesFinsDeLigneWindows(): void
    {
        self::assertSame(
            ['APP_SECRET' => 'a1', 'APP_CLE_SECRETS' => 'b2'],
            ConfigurationInstance::lire("APP_SECRET=a1\r\nAPP_CLE_SECRETS=b2\r\n"),
        );
    }

    public function testLireConserveLeEgalDUneValeurBase64(): void
    {
        self::assertSame(['APP_CLE_SECRETS' => 'abc='], ConfigurationInstance::lire('APP_CLE_SECRETS=abc='));
    }

    public function testUneVariableAbsenteEstRempliePartout(): void
    {
        $this->ecrireFichier("APP_SECRET=s1\n");
        $_SERVER['DATA_DIR'] = $this->dossier;

        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertSame('s1', $_SERVER['APP_SECRET']);
        self::assertSame('s1', $_ENV['APP_SECRET']);
        self::assertSame('s1', getenv('APP_SECRET'));
    }

    public function testUneVariableVideEstRemplie(): void
    {
        $this->ecrireFichier("APP_SECRET=s1\n");
        $_SERVER['DATA_DIR'] = $this->dossier;
        $_SERVER['APP_SECRET'] = '';

        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertSame('s1', $_SERVER['APP_SECRET']);
    }

    public function testUneVariableDejaFournieNEstPasEcrasee(): void
    {
        $this->ecrireFichier("APP_SECRET=du-fichier\nAPP_CLE_SECRETS=cle-fichier\n");
        $_SERVER['DATA_DIR'] = $this->dossier;
        $_SERVER['APP_SECRET'] = 'fourni';

        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertSame('fourni', $_SERVER['APP_SECRET']);
        self::assertFalse(getenv('APP_SECRET'));
        self::assertSame('cle-fichier', $_SERVER['APP_CLE_SECRETS']);
    }

    public function testSansDataDirRienNeChange(): void
    {
        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertArrayNotHasKey('APP_SECRET', $_SERVER);
        self::assertFalse(getenv('APP_SECRET'));
    }

    public function testUnDataDirRelatifEstIgnore(): void
    {
        $this->ecrireFichier("APP_SECRET=s1\n");
        $_SERVER['DATA_DIR'] = ltrim($this->dossier, '/');

        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertArrayNotHasKey('APP_SECRET', $_SERVER);
    }

    public function testUnFichierAbsentLaisseTout(): void
    {
        $_SERVER['DATA_DIR'] = $this->dossier;

        ConfigurationInstance::chargerDepuisEnvironnement();

        self::assertArrayNotHasKey('APP_SECRET', $_SERVER);
        self::assertArrayNotHasKey('APP_SECRET', $_ENV);
    }
}
