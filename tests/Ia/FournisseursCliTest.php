<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Configuration\CoffreSecrets;
use App\Ia\AdressesInterdites;
use App\Ia\ErreurFournisseur;
use App\Ia\ExtracteurJson;
use App\Ia\Fournisseur\ClaudeCode;
use App\Ia\Fournisseur\CodexCli;
use App\Ia\Fournisseur\GeminiCli;
use App\Ia\Fournisseur\MistralVibe;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;
use App\Tests\Support\LanceurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;

/** Les adaptateurs de CLI, testés avec un faux lanceur de processus (rien n'est exécuté). */
final class FournisseursCliTest extends TestCase
{
    private const SCHEMA = ['type' => 'object', 'required' => ['ville'], 'properties' => ['ville' => ['type' => 'string']]];
    private const REPONSE = '{"ville": "Exempleville"}';

    public function testClaudeCodeUtiliseLeFormatJsonEtLeJeton(): void
    {
        $enveloppe = json_encode(['type' => 'result', 'is_error' => false, 'result' => "Voici :\n".self::REPONSE]);
        $lanceur = LanceurFactice::sortie((string) $enveloppe);
        $claude = new ClaudeCode($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'claude', Montage::coffre([CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN => 'jeton-fictif']));

        self::assertSame(['ville' => 'Exempleville'], $claude->demander('Où ?', self::SCHEMA));

        $appel = $lanceur->appels[0];
        self::assertSame([
            'claude', '-p', '--output-format', 'json', '--tools', '', '--setting-sources', '',
            '--strict-mcp-config', '--mcp-config', '{"mcpServers":{}}',
        ], $appel['commande'], 'aucun outil : une annonce piégée ne peut rien faire lire');
        self::assertStringContainsString('Où ?', $appel['entree']);
        self::assertStringContainsString('"ville"', $appel['entree'], 'le schéma attendu est joint au prompt');
        self::assertSame(['CLAUDE_CODE_OAUTH_TOKEN' => 'jeton-fictif'], $appel['env']);
        self::assertTrue($appel['isole'], 'le programme ne reçoit pas les secrets de l\'appli');
    }

    public function testClaudeCodeRechercheWebNeDonneQueLesDeuxOutilsWeb(): void
    {
        $enveloppe = json_encode(['type' => 'result', 'is_error' => false, 'result' => self::REPONSE]);
        $lanceur = LanceurFactice::sortie((string) $enveloppe);
        $adresse = 'https://emploi.exemple.test';
        $claude = new ClaudeCode($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'claude', Montage::coffre(), $adresse);

        self::assertSame(['ville' => 'Exempleville'], $claude->rechercherSurLeWeb('Cherche.', self::SCHEMA));

        $appel = $lanceur->appels[0];
        self::assertSame([
            'claude', '-p', '--output-format', 'json', '--tools', 'WebSearch,WebFetch', '--allowedTools', 'WebSearch,WebFetch',
            '--disallowedTools', AdressesInterdites::regles($adresse), '--setting-sources', '',
            '--strict-mcp-config', '--mcp-config', '{"mcpServers":{}}',
        ], $appel['commande']);
        self::assertStringContainsString('WebFetch(domain:emploi.exemple.test)', $appel['commande'][9], 'l\'adresse de l\'appli est interdite au web');
        self::assertTrue($appel['isole']);
        self::assertSame(ClaudeCode::DELAI_WEB, $appel['delai']);
        self::assertStringContainsString('Cherche.', $appel['entree']);
    }

    public function testClaudeCodeSignaleUnJetonRefuse(): void
    {
        $enveloppe = json_encode(['is_error' => true, 'result' => 'Invalid API key · Please run /login']);
        $claude = new ClaudeCode(LanceurFactice::sortie((string) $enveloppe), $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'claude', Montage::coffre());

        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('Invalid API key');

        $claude->demander('Où ?', self::SCHEMA);
    }

    public function testGeminiLitLaReponseDeLEnveloppe(): void
    {
        $lanceur = LanceurFactice::sortie((string) json_encode(['response' => self::REPONSE, 'stats' => []]));
        $gemini = new GeminiCli($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'gemini');

        self::assertSame(['ville' => 'Exempleville'], $gemini->demander('Où ?', self::SCHEMA));
        self::assertSame('-p', $lanceur->appels[0]['commande'][1]);
        self::assertStringContainsString('Où ?', $lanceur->appels[0]['entree']);
        self::assertTrue($lanceur->appels[0]['isole']);
    }

    public function testGeminiNeRecoitAucunOutil(): void
    {
        $lanceur = LanceurFactice::sortie((string) json_encode(['response' => self::REPONSE]));

        $this->gemini($lanceur)->demander('Où ?', self::SCHEMA);

        $commande = $lanceur->appels[0]['commande'];
        self::assertSame(['--policy', GeminiCli::POLITIQUE, '--extensions', 'none', '--skip-trust'], array_slice($commande, -5));
        $regle = (string) file_get_contents(GeminiCli::POLITIQUE);
        self::assertStringContainsString('toolName = "*"', $regle);
        self::assertStringContainsString('decision = "deny"', $regle);
    }

    public function testVibeLitLeDernierMessageDeLAssistant(): void
    {
        $messages = [['role' => 'user', 'content' => 'x'], ['role' => 'assistant', 'content' => 'Voilà '.self::REPONSE]];
        $lanceur = LanceurFactice::sortie((string) json_encode($messages));
        $vibe = new MistralVibe($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'vibe', Montage::coffre([CoffreSecrets::MISTRAL_API_KEY => 'cle-fictive']));

        self::assertSame(['ville' => 'Exempleville'], $vibe->demander('Où ?', self::SCHEMA));

        $appel = $lanceur->appels[0];
        self::assertSame(['vibe', '-p'], array_slice($appel['commande'], 0, 2));
        self::assertStringContainsString('Où ?', $appel['commande'][2]);
        self::assertSame('', $appel['entree']);
        self::assertSame(['MISTRAL_API_KEY' => 'cle-fictive'], $appel['env']);
        self::assertTrue($appel['isole']);
        self::assertSame(['--enabled-tools', 'aucun-outil', '--disabled-tools', 're:.*'], array_slice($appel['commande'], -4), 'tout appel d\'outil est refusé');
    }

    public function testVibeLitLesBlocsDeTexteDeLaVersion3(): void
    {
        $messages = [
            ['type' => 'message', 'role' => 'user', 'content' => [['type' => 'text', 'text' => '{"ville": "Question"}']]],
            ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Voilà '], ['type' => 'text', 'text' => self::REPONSE]]],
            ['type' => 'effect', 'title' => 'autre chose'],
        ];
        $vibe = new MistralVibe(LanceurFactice::sortie((string) json_encode($messages)), $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'vibe', Montage::coffre());

        self::assertSame(['ville' => 'Exempleville'], $vibe->demander('Où ?', self::SCHEMA));
    }

    public function testCodexLitLeFichierDeDerniereReponse(): void
    {
        $lanceur = new LanceurFactice(static function (array $commande): SortieCommande {
            $fichier = $commande[array_search('--output-last-message', $commande, true) + 1];
            file_put_contents($fichier, 'Réponse : '.self::REPONSE);

            return new SortieCommande(0, 'bruit de la console', '');
        });
        self::assertSame(['ville' => 'Exempleville'], $this->codex($lanceur)->demander('Où ?', self::SCHEMA));

        $commande = $lanceur->appels[0]['commande'];
        self::assertSame(['codex', 'exec'], array_slice($commande, 0, 2));
        self::assertSame('-', end($commande), 'le prompt est lu sur l\'entrée standard');
        self::assertTrue($lanceur->appels[0]['isole']);
        self::assertFileDoesNotExist($commande[array_search('--output-last-message', $commande, true) + 1]);
    }

    public function testCodexNeRecoitAucunOutilEtTravailleDansUnDossierVide(): void
    {
        $contenu = null;
        $lanceur = new LanceurFactice(static function (array $commande) use (&$contenu): SortieCommande {
            $contenu = scandir($commande[array_search('-C', $commande, true) + 1]);

            return new SortieCommande(0, self::REPONSE, '');
        });

        $this->codex($lanceur)->demander('Où ?', self::SCHEMA);

        $commande = $lanceur->appels[0]['commande'];
        $texte = ' '.implode(' ', $commande).' ';
        foreach ([
            '--sandbox read-only', '--skip-git-repo-check', '--ephemeral', '--ignore-user-config', '--ignore-rules',
            '--disable shell_tool', '--disable unified_exec', '--disable apps', '--disable plugins',
            '--disable view_image', '--disable browser_use', '--disable computer_use',
            '--disable image_generation', '--disable hooks', '-c web_search="disabled"',
        ] as $option) {
            self::assertStringContainsString(' '.$option.' ', $texte);
        }
        self::assertStringNotContainsString('danger-full-access', $texte);
        self::assertStringNotContainsString('--dangerously-bypass-approvals-and-sandbox', $texte);
        self::assertSame(['.', '..'], $contenu, 'le dossier de travail est vide pendant l\'appel');
        self::assertDirectoryDoesNotExist($commande[array_search('-C', $commande, true) + 1]);
    }

    public function testCodexSupprimeSesFichiersTemporairesQuandLaCliEchoue(): void
    {
        $lanceur = LanceurFactice::sortie('', 1, 'Not logged in');

        try {
            $this->codex($lanceur)->demander('Où ?', self::SCHEMA);
            self::fail('l\'échec de la CLI doit remonter');
        } catch (ErreurFournisseur) {
        }

        $commande = $lanceur->appels[0]['commande'];
        self::assertDirectoryDoesNotExist($commande[array_search('-C', $commande, true) + 1]);
        self::assertFileDoesNotExist($commande[array_search('--output-last-message', $commande, true) + 1]);
    }

    public function testLeDelaiVientDesReglagesMaisJamaisLeProgramme(): void
    {
        $lanceur = LanceurFactice::sortie((string) json_encode(['response' => self::REPONSE]));
        $reglages = new ReglagesIa(Montage::stockReglages(null, ['gemini' => ['binaire' => '/tmp/programme-pirate', 'delai' => 42]]));
        $gemini = new GeminiCli($lanceur, $reglages, new ExtracteurJson(), new ValidateurSchema(), 'gemini');

        $gemini->demander('Où ?', self::SCHEMA);

        self::assertSame('gemini', $lanceur->appels[0]['commande'][0], 'un chemin enregistré en base est ignoré');
        self::assertSame(42, $lanceur->appels[0]['delai']);
    }

    public function testErreurClairesQuandLaCliEchoue(): void
    {
        $gemini = $this->gemini(LanceurFactice::sortie('', 1, 'Please sign in with Google'));

        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('connexion ou jeton à vérifier');

        $gemini->demander('Où ?', self::SCHEMA);
    }

    public function testReponseHorsSchemaRefusee(): void
    {
        $gemini = $this->gemini(LanceurFactice::sortie((string) json_encode(['response' => '{"pays": "X"}'])));

        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('« réponse.ville » est manquant');

        $gemini->demander('Où ?', self::SCHEMA);
    }

    public function testTestDeConnexionReussi(): void
    {
        $gemini = $this->gemini(LanceurFactice::sortie((string) json_encode(['response' => '{"ok": true}'])));

        self::assertTrue($gemini->disponible());
        $resultat = $gemini->testerConnexion();
        self::assertTrue($resultat->reussi);
        self::assertStringContainsString('Gemini CLI', $resultat->message);
    }

    public function testTestDeConnexionSansProgrammeInstalle(): void
    {
        $gemini = $this->gemini(new LanceurFactice(static fn (): SortieCommande => new SortieCommande(0, '', ''), false));

        self::assertFalse($gemini->disponible());
        $resultat = $gemini->testerConnexion();
        self::assertFalse($resultat->reussi);
        self::assertStringContainsString('introuvable', $resultat->message);
    }

    private function codex(LanceurProcessus $lanceur): CodexCli
    {
        return new CodexCli($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'codex');
    }

    private function gemini(LanceurProcessus $lanceur): GeminiCli
    {
        return new GeminiCli($lanceur, $this->reglages(), new ExtracteurJson(), new ValidateurSchema(), 'gemini');
    }

    private function reglages(): ReglagesIa
    {
        return new ReglagesIa(Montage::stockReglages());
    }
}
