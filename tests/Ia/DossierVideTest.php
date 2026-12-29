<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\DossierVide;
use PHPUnit\Framework\TestCase;

/**
 * Le dossier stable est partagé entre processus : chaque test n'y laisse rien plus longtemps que nécessaire
 * (le fichier posé pour forcer le dossier de secours est retiré dans tearDown).
 */
final class DossierVideTest extends TestCase
{
    private ?string $intrus = null;
    private bool $stableCree = false;

    protected function tearDown(): void
    {
        if (null !== $this->intrus && is_file($this->intrus)) {
            unlink($this->intrus);
        }
        if ($this->stableCree) {
            @rmdir(self::stable());
        }
    }

    private static function stable(): string
    {
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();

        return sys_get_temp_dir().'/vntp-ia-vide-'.$uid;
    }

    /** Rend le dossier stable non vide. */
    private function remplirLeDossierStable(): void
    {
        $stable = self::stable();
        if (!is_dir($stable)) {
            mkdir($stable, 0700);
            $this->stableCree = true;
        }
        $this->intrus = $stable.'/intrus-'.bin2hex(random_bytes(4)).'.txt';
        file_put_contents($this->intrus, 'fictif');
    }

    public function testLeDossierEstStableVideEtAuxDroitsPrivesEntreDeuxAppels(): void
    {
        $dossiers = [];
        $action = static function (string $dossier) use (&$dossiers): string {
            $dossiers[] = ['chemin' => $dossier, 'contenu' => scandir($dossier), 'droits' => fileperms($dossier) & 0777];

            return 'fait';
        };

        self::assertSame('fait', DossierVide::pendant(static fn (string $d): string => $action($d)));
        self::assertSame('fait', DossierVide::pendant(static fn (string $d): string => $action($d)));

        self::assertSame(['.', '..'], $dossiers[0]['contenu']);
        self::assertSame(0700, $dossiers[0]['droits']);
        self::assertSame($dossiers[0]['chemin'], $dossiers[1]['chemin'], 'le même dossier d\'un appel à l\'autre');
        self::assertSame(self::stable(), $dossiers[0]['chemin']);
    }

    public function testUnDossierDeSecoursVideEstUtiliseEtSupprimeQuandLeStableNEstPasVide(): void
    {
        $this->remplirLeDossierStable();
        $vu = null;

        DossierVide::pendant(static function (string $dossier) use (&$vu): void {
            $vu = ['chemin' => $dossier, 'contenu' => scandir($dossier)];
        });

        self::assertNotNull($vu);
        self::assertNotSame(self::stable(), $vu['chemin']);
        self::assertSame(['.', '..'], $vu['contenu']);
        self::assertDirectoryDoesNotExist($vu['chemin'], 'le dossier de secours est supprimé');
        self::assertFileExists((string) $this->intrus, 'le contenu du dossier stable n\'est pas touché');
    }

    public function testLeDossierDeSecoursEstSupprimeMemeSiLActionLeve(): void
    {
        $this->remplirLeDossierStable();
        $chemin = null;

        try {
            DossierVide::pendant(static function (string $dossier) use (&$chemin): never {
                $chemin = $dossier;
                file_put_contents($dossier.'/reste.txt', 'fictif');
                throw new \RuntimeException('échec fictif');
            });
            self::fail('l\'exception de l\'action doit remonter');
        } catch (\RuntimeException $e) {
            self::assertSame('échec fictif', $e->getMessage());
        }

        self::assertNotNull($chemin);
        self::assertDirectoryDoesNotExist($chemin);
    }
}
