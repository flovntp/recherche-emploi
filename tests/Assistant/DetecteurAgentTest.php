<?php

declare(strict_types=1);

namespace App\Tests\Assistant;

use App\Assistant\Etape\DetecteurAgent;
use App\Ia\ExtracteurJson;
use App\Ia\Fournisseur\CodexCli;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;
use App\Tests\Support\LanceurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

/** La version de la CLI n'est demandée au programme qu'une fois : le résultat est gardé tant que le programme ne change pas. */
final class DetecteurAgentTest extends TestCase
{
    private const MINUTE = 60;

    private string $dossier;
    private string $programme;
    private MockClock $horloge;
    private DetecteurAgent $detecteur;
    private LanceurFactice $faux;
    private int $code = 0;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-detecteur-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $this->programme = $this->dossier.'/agent-fictif';
        touch($this->programme, 1_700_000_000);
        // L'heure réelle au départ : le cache calcule l'expiration avec elle, et la compare à cette horloge.
        $this->horloge = new MockClock();
        $this->faux = new LanceurFactice(fn (): SortieCommande => new SortieCommande($this->code, "agent-fictif 1.2.3\nautre ligne", ''));
        $this->detecteur = new DetecteurAgent($this->lanceurSurFichierReel(), new ArrayAdapter(clock: $this->horloge));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testLeProgrammeNEstLanceQuUneFoisPourDeuxAppels(): void
    {
        $fournisseur = $this->fournisseur();

        self::assertSame('agent-fictif 1.2.3', $this->detecteur->version($fournisseur));
        self::assertSame('agent-fictif 1.2.3', $this->detecteur->version($fournisseur));

        self::assertCount(1, $this->faux->appels);
        self::assertSame([$this->programme, '--version'], $this->faux->appels[0]['commande']);
    }

    public function testUneAutreDateDeModificationDuProgrammeLeRelance(): void
    {
        $fournisseur = $this->fournisseur();
        $this->detecteur->version($fournisseur);

        touch($this->programme, 1_700_000_500);
        clearstatcache();
        $this->detecteur->version($fournisseur);

        self::assertCount(2, $this->faux->appels);
    }

    public function testUnProgrammeQuiNeRepondPasEstReessayeApresUneMinute(): void
    {
        $fournisseur = $this->fournisseur();
        $this->code = 1;
        self::assertNull($this->detecteur->version($fournisseur));

        $this->horloge->sleep(self::MINUTE - 1);
        self::assertNull($this->detecteur->version($fournisseur));
        self::assertCount(1, $this->faux->appels, 'pas de nouvel essai avant une minute');

        $this->code = 0;
        $this->horloge->sleep(2);
        self::assertSame('agent-fictif 1.2.3', $this->detecteur->version($fournisseur));
        self::assertCount(2, $this->faux->appels);
    }

    public function testUnProgrammeIntrouvableNeLanceRien(): void
    {
        $fournisseur = $this->fournisseur(false);

        self::assertNull($this->detecteur->version($fournisseur));
        self::assertSame([], $this->faux->appels);
    }

    private function fournisseur(bool $present = true): CodexCli
    {
        $binaire = $present ? $this->programme : $this->dossier.'/absent';

        return new CodexCli($this->lanceurSurFichierReel(), new ReglagesIa(Montage::stockReglages()), new ExtracteurJson(), new ValidateurSchema(), $binaire);
    }

    /** Le faux lanceur compte les appels ; « résoudre » rend le chemin d'un fichier réel (sa date de modification se lit). */
    private function lanceurSurFichierReel(): LanceurProcessus
    {
        $faux = $this->faux;

        return new class($faux) implements LanceurProcessus {
            public function __construct(private readonly LanceurFactice $faux)
            {
            }

            public function resoudre(string $binaire): ?string
            {
                return is_file($binaire) ? $binaire : null;
            }

            public function lancer(string $nom, array $commande, string $entree, int $delai, array $env = [], bool $isole = true): SortieCommande
            {
                return $this->faux->lancer($nom, $commande, $entree, $delai, $env, $isole);
            }
        };
    }
}
