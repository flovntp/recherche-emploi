<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Configuration\CoffreSecrets;
use App\Ia\ErreurFournisseur;
use App\Ia\ExtracteurJson;
use App\Ia\FournisseurAvecMcp;
use App\Ia\FournisseurCli;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\ReponseConversation;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;

/** Claude Code : `claude -p --output-format json`, jeton CLAUDE_CODE_OAUTH_TOKEN (obtenu par `claude setup-token`). */
final class ClaudeCode extends FournisseurCli implements FournisseurAvecMcp
{
    /** Nom du serveur dans la configuration MCP : ses outils s'appellent mcp__<nom>__<outil>. */
    public const SERVEUR_MCP = 'vntp-emploi';

    public function __construct(
        LanceurProcessus $lanceur,
        ReglagesIa $reglages,
        ExtracteurJson $extracteur,
        ValidateurSchema $validateur,
        string $binaireParDefaut,
        private readonly CoffreSecrets $coffre,
    ) {
        parent::__construct($lanceur, $reglages, $extracteur, $validateur, $binaireParDefaut);
    }

    public function identifiant(): string
    {
        return 'claude';
    }

    public function nom(): string
    {
        return 'Claude Code';
    }

    protected function arguments(string $prompt): array
    {
        return ['-p', '--output-format', 'json'];
    }

    protected function environnement(): array
    {
        $jeton = $this->coffre->lire(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN);

        return null === $jeton ? [] : [CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN => $jeton];
    }

    /** En cas d'échec, `claude` écrit l'erreur lisible dans l'enveloppe JSON de la sortie standard. */
    protected function verifierSortie(SortieCommande $sortie): void
    {
        $enveloppe = $sortie->reussie() ? null : $this->decoderEnveloppe($sortie->sortie);
        if (is_string($enveloppe['result'] ?? null)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $this->sansSecret($enveloppe['result']));
        }
        parent::verifierSortie($sortie);
    }

    protected function sansSecret(string $texte): string
    {
        return $this->coffre->masquer($texte);
    }

    /**
     * Un tour de discussion : seuls les outils du serveur MCP de l'appli sont disponibles (--tools "" retire les outils
     * intégrés, --strict-mcp-config ignore toute autre configuration MCP, --allowedTools autorise ce serveur sans demande).
     * La session est reprise par --resume ; son identifiant vient de l'enveloppe JSON.
     */
    public function discuter(string $message, ?string $session, string $fichierMcp, string $consignes): ReponseConversation
    {
        $arguments = ['-p', '--output-format', 'json', '--mcp-config', $fichierMcp, '--strict-mcp-config',
            '--tools', '', '--allowedTools', 'mcp__'.self::SERVEUR_MCP.'__*', '--append-system-prompt', $consignes];
        if (null !== $session && '' !== $session) {
            array_push($arguments, '--resume', $session);
        }
        $enveloppe = $this->decoderEnveloppe($this->executer($arguments, $message));
        if (null === $enveloppe || !is_string($enveloppe['result'] ?? null)) {
            throw ErreurFournisseur::reponseInvalide('enveloppe JSON absente');
        }
        if (true === ($enveloppe['is_error'] ?? false)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $this->sansSecret($enveloppe['result']));
        }
        $nouvelle = $enveloppe['session_id'] ?? null;

        return new ReponseConversation($enveloppe['result'], is_string($nouvelle) && '' !== $nouvelle ? $nouvelle : $session);
    }

    protected function extraireTexte(string $sortie): string
    {
        $enveloppe = $this->decoderEnveloppe($sortie);
        if (null === $enveloppe || !isset($enveloppe['result']) || !is_string($enveloppe['result'])) {
            return $sortie;
        }
        if (true === ($enveloppe['is_error'] ?? false)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $this->sansSecret($enveloppe['result']));
        }

        return $enveloppe['result'];
    }
}
