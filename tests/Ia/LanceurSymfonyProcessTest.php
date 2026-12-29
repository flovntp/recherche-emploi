<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\ErreurFournisseur;
use App\Ia\LanceurSymfonyProcess;
use PHPUnit\Framework\TestCase;

/** Vrais processus, avec l'interpréteur PHP comme faux binaire de CLI. */
final class LanceurSymfonyProcessTest extends TestCase
{
    public function testTransmetLEntreeParStdinEtRecupereLaSortie(): void
    {
        $sortie = (new LanceurSymfonyProcess())->lancer('Faux', [PHP_BINARY, '-r', 'echo strtoupper(stream_get_contents(STDIN));'], 'bonjour', 10);

        self::assertTrue($sortie->reussie());
        self::assertSame('BONJOUR', $sortie->sortie);
    }

    public function testTransmetLEnvironnementEtLeCodeDeSortie(): void
    {
        $sortie = (new LanceurSymfonyProcess())->lancer(
            'Faux',
            [PHP_BINARY, '-r', 'fwrite(STDERR, getenv("JETON_FICTIF")); exit(3);'],
            '',
            10,
            ['JETON_FICTIF' => 'abc', 'XDEBUG_MODE' => 'off'], // Xdebug actif écrirait sur stderr
        );

        self::assertSame(3, $sortie->code);
        self::assertSame('abc', $sortie->erreurs);
    }

    public function testBinaireIntrouvable(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('introuvable');

        (new LanceurSymfonyProcess())->lancer('Faux', ['programme-qui-n-existe-pas-vntp'], '', 5);
    }

    public function testDelaiDepasse(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('n\'a pas répondu en 1 secondes');

        (new LanceurSymfonyProcess())->lancer('Faux', [PHP_BINARY, '-r', 'sleep(10);'], '', 1);
    }

    private const SECRETS_APPLI = [
        'APP_SECRET', 'APP_CLE_SECRETS', 'DATABASE_URL', 'ADZUNA_APP_KEY', 'FRANCE_TRAVAIL_CLIENT_SECRET',
        'VAPID_PRIVATE_KEY', 'MISTRAL_API_KEY', 'CLAUDE_CODE_OAUTH_TOKEN',
    ];

    /** @var array<string, array{env: ?string, serveur: ?string, getenv: string|false}> */
    private array $sauvegarde = [];

    protected function tearDown(): void
    {
        foreach ($this->sauvegarde as $cle => $ancien) {
            $this->restaurer($_ENV, $cle, $ancien['env']);
            $this->restaurer($_SERVER, $cle, $ancien['serveur']);
            false === $ancien['getenv'] ? putenv($cle) : putenv($cle.'='.$ancien['getenv']);
        }
        $this->sauvegarde = [];
    }

    /** @param array<string, mixed> $tableau */
    private function restaurer(array &$tableau, string $cle, ?string $ancien): void
    {
        if (null === $ancien) {
            unset($tableau[$cle]);
        } else {
            $tableau[$cle] = $ancien;
        }
    }

    /** Pose une valeur fictive dans les trois endroits où PHP garde l'environnement ; tearDown remet l'ancien état. */
    private function poser(string $cle, string $valeur, bool $dansEnv = true, bool $dansServer = true, bool $dansGetenv = true): void
    {
        $this->sauvegarde[$cle] ??= [
            'env' => isset($_ENV[$cle]) ? (string) $_ENV[$cle] : null,
            'serveur' => isset($_SERVER[$cle]) ? (string) $_SERVER[$cle] : null,
            'getenv' => getenv($cle),
        ];
        if ($dansEnv) {
            $_ENV[$cle] = $valeur;
        }
        if ($dansServer) {
            $_SERVER[$cle] = $valeur;
        }
        if ($dansGetenv) {
            putenv($cle.'='.$valeur);
        }
    }

    /**
     * Lance PHP, qui rend en JSON son environnement, son dossier de travail et le contenu de celui-ci.
     *
     * @param array<string, string> $env
     *
     * @return array{env: array<string, string>, cwd: string, contenu: list<string>, droits: int}
     */
    private function sonder(array $env = [], bool $isole = true): array
    {
        $code = 'echo json_encode(["env" => getenv(), "cwd" => getcwd(), "contenu" => array_values(array_diff(scandir("."), [".", ".."])), "droits" => fileperms(".") & 0777]);';
        $sortie = (new LanceurSymfonyProcess())->lancer('Faux', [PHP_BINARY, '-r', $code], '', 10, $env + ['XDEBUG_MODE' => 'off'], $isole);
        self::assertTrue($sortie->reussie(), $sortie->erreurs);

        return json_decode($sortie->sortie, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testLesClesDeLAppliNArriventPasAuProgrammeIsole(): void
    {
        foreach (self::SECRETS_APPLI as $cle) {
            $this->poser($cle, 'valeur-fictive-'.strtolower($cle));
        }

        $env = $this->sonder()['env'];

        foreach (self::SECRETS_APPLI as $cle) {
            self::assertArrayNotHasKey($cle, $env, $cle);
        }
    }

    public function testLesVariablesDonneesEnParametreArriventMemeSiCesSontDesSecretsDeLAppli(): void
    {
        $this->poser('MISTRAL_API_KEY', 'valeur-ambiante-fictive');

        $env = $this->sonder(['MISTRAL_API_KEY' => 'cle-donnee-fictive', 'JETON_FICTIF' => 'abc'])['env'];

        self::assertSame('cle-donnee-fictive', $env['MISTRAL_API_KEY']);
        self::assertSame('abc', $env['JETON_FICTIF']);
    }

    public function testLesVariablesPermisesArriventAuProgrammeIsole(): void
    {
        $this->poser('LANG', 'fr_FR.UTF-8');
        $this->poser('HOME', '/home/fictif');

        $env = $this->sonder()['env'];

        self::assertSame('fr_FR.UTF-8', $env['LANG']);
        self::assertSame('/home/fictif', $env['HOME']);
        self::assertSame((string) getenv('PATH'), $env['PATH']);
    }

    public function testUnProxyVenuSeulementDeLEnteteDUneRequeteWebNArrivePas(): void
    {
        $this->poser('HTTP_PROXY', 'http://proxy.exemple.test:8080', false, true, false);
        putenv('HTTP_PROXY'); // la machine qui lance les tests peut avoir un vrai proxy ; tearDown le remet

        self::assertArrayNotHasKey('HTTP_PROXY', $this->sonder()['env']);
    }

    public function testLeDossierDeTravailEstVideStablePrivePuisIdentiqueAuSuivant(): void
    {
        $premier = $this->sonder();
        $second = $this->sonder();

        self::assertSame([], $premier['contenu']);
        self::assertSame(0700, $premier['droits']);
        self::assertNotSame(getcwd(), $premier['cwd'], 'pas le dossier de l\'appli');
        self::assertSame(realpath($premier['cwd']), realpath($second['cwd']), 'le même dossier d\'un appel à l\'autre');
    }

    public function testSansIsolationLEnvironnementEtLeDossierDeLAppliSontGardes(): void
    {
        $this->poser('APP_SECRET', 'secret-fictif');

        $vu = $this->sonder([], false);

        self::assertSame('secret-fictif', $vu['env']['APP_SECRET']);
        self::assertSame(realpath((string) getcwd()), realpath($vu['cwd']));
    }

    public function testResoudreRefuseUnCheminNonExecutable(): void
    {
        $lanceur = new LanceurSymfonyProcess();

        self::assertNull($lanceur->resoudre('/chemin/inexistant/claude'));
        self::assertNull($lanceur->resoudre('  '));
        self::assertSame(PHP_BINARY, $lanceur->resoudre(PHP_BINARY));
    }
}
