<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use App\Configuration\CoffreSecrets;
use App\Configuration\ErreurSecret;

/**
 * Le jeton de /mcp et les réglages à recopier dans un client : partagés par la commande app:mcp:generer-jeton
 * et par l'étape 6 du guidage. Le jeton est enregistré chiffré ; une variable d'environnement reste prioritaire.
 */
class JetonMcp
{
    private const OCTETS = 32;

    public function __construct(
        private readonly CoffreSecrets $coffre,
        #[\SensitiveParameter]
        private readonly ?string $jetonEnvironnement = null,
    ) {
    }

    /**
     * Génère et enregistre un nouveau jeton, à la place de l'ancien.
     *
     * @throws ErreurSecret clé maîtresse absente ou invalide
     */
    public function generer(): string
    {
        $jeton = bin2hex(random_bytes(self::OCTETS));
        $this->coffre->enregistrer(CoffreSecrets::MCP_TOKEN, $jeton);

        return $jeton;
    }

    /** Le jeton que /mcp attend, ou null. */
    public function actif(): ?string
    {
        return $this->coffre->lire(CoffreSecrets::MCP_TOKEN);
    }

    /** Vrai quand le jeton vient de l'environnement du serveur : l'appli ne peut alors ni le remplacer ni l'effacer. */
    public function impose(): bool
    {
        return '' !== trim((string) $this->jetonEnvironnement);
    }

    /** Efface le jeton enregistré dans l'appli : les clients branchés avec lui sont refusés. */
    public function effacer(): void
    {
        $this->coffre->effacer(CoffreSecrets::MCP_TOKEN);
    }

    public static function commandeClaude(string $adresse, #[\SensitiveParameter] string $jeton): string
    {
        return sprintf('claude mcp add --transport http %s %s --header "Authorization: Bearer %s"', ConstructeurServeur::NOM, $adresse, $jeton);
    }

    /** Contenu de claude_desktop_config.json : un relais local (mcp-remote) vers l'adresse (voir docs/mcp.md). */
    public static function configurationDesktop(string $adresse, #[\SensitiveParameter] string $jeton): string
    {
        $arguments = ['mcp-remote', $adresse, '--header', 'Authorization: Bearer ${VNTP_MCP_TOKEN}'];
        // mcp-remote refuse http hors de la machine elle-même sans cet accord explicite.
        if (str_starts_with($adresse, 'http://') && !in_array(parse_url($adresse, \PHP_URL_HOST), ['localhost', '127.0.0.1'], true)) {
            $arguments[] = '--allow-http';
        }
        $serveur = ['command' => 'npx', 'args' => $arguments, 'env' => ['VNTP_MCP_TOKEN' => $jeton]];

        return json_encode(['mcpServers' => [ConstructeurServeur::NOM => $serveur]], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }
}
