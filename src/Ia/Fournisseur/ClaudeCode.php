<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Configuration\CoffreSecrets;
use App\Ia\AdressesInterdites;
use App\Ia\ErreurFournisseur;
use App\Ia\ExtracteurJson;
use App\Ia\FournisseurAvecMcp;
use App\Ia\FournisseurAvecWeb;
use App\Ia\ParametresFournisseur;
use App\Ia\FournisseurCli;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\ReponseConversation;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Claude Code : `claude -p --output-format json`, jeton CLAUDE_CODE_OAUTH_TOKEN (obtenu par `claude setup-token`). */
final class ClaudeCode extends FournisseurCli implements FournisseurAvecMcp, FournisseurAvecWeb
{
    /** Nom du serveur dans la configuration MCP : ses outils s'appellent mcp__<nom>__<outil>. */
    public const SERVEUR_MCP = 'vntp-emploi';

    /** Délai (secondes) d'une recherche web : bien plus long qu'une génération de texte. */
    public const DELAI_WEB = 600;

    /** Aucun serveur MCP, pas même ceux de l'utilisateur ou de son compte. */
    private const SANS_MCP = ['--strict-mcp-config', '--mcp-config', '{"mcpServers":{}}'];

    private const OUTILS_WEB = 'WebSearch,WebFetch';

    /** Ce que `claude --resume` répond quand il a effacé la session demandée. */
    private const SESSION_INTROUVABLE = 'No conversation found';

    public function __construct(
        LanceurProcessus $lanceur,
        ReglagesIa $reglages,
        ExtracteurJson $extracteur,
        ValidateurSchema $validateur,
        string $binaireParDefaut,
        private readonly CoffreSecrets $coffre,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $adresse = '',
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

    /**
     * L'appli n'attend que du texte, et le prompt contient des annonces qui peuvent être piégées : aucun outil intégré
     * (--tools ""), aucun MCP, aucun réglage local (--setting-sources "" : ni autorisations, ni crochets).
     */
    protected function arguments(string $prompt): array
    {
        return ['-p', '--output-format', 'json', '--tools', '', '--setting-sources', '', ...self::SANS_MCP];
    }

    protected function environnement(): array
    {
        $jeton = $this->coffre->lire(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN);

        return null === $jeton ? [] : [CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN => $jeton];
    }

    /** En cas d'échec, `claude` écrit l'erreur lisible dans l'enveloppe JSON de la sortie standard. */
    protected function verifierSortie(SortieCommande $sortie): void
    {
        if (!$sortie->reussie()) {
            $this->signalerSessionPerdue($sortie->sortie.$sortie->erreurs);
        }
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
     * Aucun réglage local (--setting-sources "") : ni autorisations, ni crochets de la personne.
     */
    public function discuter(string $message, ?string $session, string $fichierMcp, string $consignes): ReponseConversation
    {
        $arguments = ['-p', '--output-format', 'json', '--mcp-config', $fichierMcp, '--strict-mcp-config',
            '--tools', '', '--allowedTools', 'mcp__'.self::SERVEUR_MCP.'__*', '--setting-sources', '',
            '--append-system-prompt', $consignes];
        if (null !== $session && '' !== $session) {
            array_push($arguments, '--resume', $session);
        }
        // Pas d'isolement : le serveur MCP de l'appli, lancé par Claude, a besoin de la base et de la clé de chiffrement,
        // et la reprise de session (--resume) dépend du dossier de travail. Claude n'a aucun outil pour lire l'environnement.
        $sortie = $this->executer($arguments, $message, isole: false);
        $enveloppe = $this->decoderEnveloppe($sortie);
        if (!is_string($enveloppe['result'] ?? null) || true === ($enveloppe['is_error'] ?? false)) {
            $this->signalerSessionPerdue($sortie);
        }
        if (null === $enveloppe || !is_string($enveloppe['result'] ?? null)) {
            throw ErreurFournisseur::reponseInvalide('enveloppe JSON absente');
        }
        if (true === ($enveloppe['is_error'] ?? false)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $this->sansSecret($enveloppe['result']));
        }
        $nouvelle = $enveloppe['session_id'] ?? null;

        return new ReponseConversation($enveloppe['result'], is_string($nouvelle) && '' !== $nouvelle ? $nouvelle : $session);
    }

    /** À n'appeler que sur un échec : une réponse réussie peut citer cette phrase. @throws ErreurFournisseur */
    private function signalerSessionPerdue(string $sortie): void
    {
        if (str_contains($sortie, self::SESSION_INTROUVABLE)) {
            throw ErreurFournisseur::sessionPerdue($this->nom());
        }
    }

    /**
     * Recherche web : seuls les deux outils intégrés WebSearch et WebFetch (ni Bash, ni écriture, ni MCP :
     * --strict-mcp-config avec une configuration vide ignore celle de l'utilisateur), autorisés sans demande.
     * WebFetch ne peut ouvrir ni le réseau local ni l'appli (voir AdressesInterdites).
     */
    public function rechercherSurLeWeb(string $prompt, array $schema): array
    {
        $sortie = $this->executer($this->argumentsWeb(), $this->composerPrompt($prompt, $schema), $this->delaiWeb());

        return $this->lireJson($this->extraireTexte($sortie), $schema);
    }

    /** @return list<string> */
    private function argumentsWeb(): array
    {
        return ['-p', '--output-format', 'json', '--tools', self::OUTILS_WEB, '--allowedTools', self::OUTILS_WEB,
            '--disallowedTools', AdressesInterdites::regles($this->adresse), '--setting-sources', '', ...self::SANS_MCP];
    }

    private function delaiWeb(): int
    {
        return min(ParametresFournisseur::DELAI_MAX, max(self::DELAI_WEB, $this->parametres()->delai));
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
