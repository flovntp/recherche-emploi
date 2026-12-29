<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Ia\ErreurFournisseur;
use App\Ia\SortieCommande;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\LanceurFactice;

/** Lancement de Claude Code : serveur MCP de l'appli seulement, fichier temporaire supprimé, session reprise, autres fournisseurs sans outils. */
final class DiscussionClaudeTest extends BaseDiscussionTestCase
{
    /** @return list<string> */
    private function arguments(int $appel = 0): array
    {
        return $this->lanceur->appels[$appel]['commande'];
    }

    private function valeurApres(string $option, int $appel = 0): ?string
    {
        $position = array_search($option, $this->arguments($appel), true);

        return false === $position ? null : $this->arguments($appel)[$position + 1] ?? null;
    }

    public function testLaCommandeDonneLeServeurMcpDeLAppliEtLeFichierTemporaireEstSupprime(): void
    {
        $vu = [];
        $this->lanceur = new LanceurFactice(function (array $commande) use (&$vu): SortieCommande {
            $fichier = $commande[array_search('--mcp-config', $commande, true) + 1];
            $vu = ['fichier' => $fichier, 'existe' => is_file($fichier), 'contenu' => json_decode((string) file_get_contents($fichier), true)];

            return $this->enveloppe('Bonjour Camille.');
        });
        $this->assembler($this->claude($this->lanceur));

        $this->discussion->envoyer('Bonjour');

        self::assertTrue($vu['existe'], 'le fichier existe pendant le tour');
        self::assertFileDoesNotExist($vu['fichier'], 'et il est supprimé ensuite');
        $serveur = $vu['contenu']['mcpServers']['vntp-emploi'];
        self::assertSame(['/projet/exemple/bin/console', 'app:mcp:serveur', '--env=test'], $serveur['args']);
        self::assertArrayNotHasKey('env', $serveur, 'aucun secret dans le fichier');
        $commande = $this->arguments();
        self::assertSame(['claude', '-p', '--output-format', 'json'], array_slice($commande, 0, 4));
        self::assertContains('--strict-mcp-config', $commande);
        self::assertSame('', $this->valeurApres('--tools'), 'aucun outil intégré : l\'IA n\'agit que par le serveur MCP');
        self::assertSame('mcp__vntp-emploi__*', $this->valeurApres('--allowedTools'));
        self::assertSame('Bonjour', $this->lanceur->appels[0]['entree']);
    }

    public function testLaDiscussionIgnoreLesReglagesLocauxEtResteNonIsolee(): void
    {
        $this->monter();

        $this->discussion->envoyer('Bonjour');

        $commande = $this->arguments();
        $position = array_search('--append-system-prompt', $commande, true);
        self::assertIsInt($position);
        self::assertSame(['--setting-sources', ''], array_slice($commande, $position - 2, 2), 'aucun réglage local, juste avant les consignes');
        self::assertFalse($this->lanceur->appels[0]['isole'], 'le serveur MCP de l\'appli a besoin de la base');
    }

    public function testLeFichierTemporaireEstSupprimeMemeEnCasDErreur(): void
    {
        $fichier = null;
        $this->lanceur = new LanceurFactice(function (array $commande) use (&$fichier): never {
            $fichier = $commande[array_search('--mcp-config', $commande, true) + 1];
            throw ErreurFournisseur::delaiDepasse('Claude Code', 180);
        });
        $this->assembler($this->claude($this->lanceur));

        $this->discussion->envoyer('Bonjour');

        self::assertNotNull($fichier);
        self::assertFileDoesNotExist($fichier);
        self::assertSame(['utilisateur', 'delai'], $this->roles());
    }

    public function testLaSessionEstReprisePuisOubliee(): void
    {
        $this->monter();

        $this->discussion->envoyer('Premier message');
        $this->discussion->envoyer('Second message');
        $this->discussion->nouvelle();
        $this->discussion->envoyer('Après la nouvelle discussion');

        self::assertNull($this->valeurApres('--resume', 0), 'la première fois, aucune session à reprendre');
        self::assertSame(self::SESSION, $this->valeurApres('--resume', 1));
        self::assertNull($this->valeurApres('--resume', 2), '« Nouvelle discussion » repart à zéro');
        self::assertSame(self::SESSION, $this->historique->session());
    }

    public function testUneErreurDuFournisseurGardeLeMessageEtReessayerLeRejoue(): void
    {
        $this->lanceur = new LanceurFactice(static fn (): SortieCommande => new SortieCommande(1, '', 'Please run /login'));
        $this->assembler($this->claude($this->lanceur));
        $this->discussion->envoyer('Bonjour Claude');

        self::assertSame(['utilisateur', 'erreur'], $this->roles());
        self::assertTrue($this->panneau->donnees()['reessayable']);

        $this->monter(null, 'Bonjour Camille.');
        $this->discussion->reessayer();

        self::assertSame(['utilisateur', 'assistant'], $this->roles(), 'l\'erreur est remplacée, le message n\'est pas retapé');
        self::assertSame('Bonjour Claude', $this->lanceur->appels[0]['entree']);
        self::assertFalse($this->panneau->donnees()['reessayable']);
    }

    public function testUnAutreFournisseurRecoitLHistoriqueSansOutilsEtLInterfaceLeDit(): void
    {
        $factice = new FournisseurFactice([['reponse' => 'Bonjour Camille.'], ['reponse' => 'Avec plaisir.']], 'codex');
        $this->assembler($factice);

        $this->discussion->envoyer('Bonjour');
        $this->discussion->envoyer('Peux-tu noter Acme Exemple ?');

        self::assertStringContainsString('aucun outil', $factice->prompts[1]);
        self::assertStringContainsString('Utilisateur : Bonjour', $factice->prompts[1]);
        self::assertStringContainsString('Assistant : Bonjour Camille.', $factice->prompts[1]);
        self::assertSame(1, substr_count($factice->prompts[1], 'Peux-tu noter Acme Exemple ?'), 'le nouveau message n\'est pas dupliqué');
        self::assertSame(['utilisateur', 'assistant', 'utilisateur', 'assistant'], $this->roles());
        self::assertTrue($this->panneau->donnees()['sansMcp']);
        self::assertNull($this->historique->session());
    }
}
