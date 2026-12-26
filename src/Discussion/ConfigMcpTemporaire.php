<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Ia\Fournisseur\ClaudeCode;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Fichier de configuration MCP donné à `claude --mcp-config` : le serveur stdio de l'appli (`php bin/console app:mcp:serveur`).
 * Aucun secret dedans (le serveur lit lui-même la base et le coffre) ; le fichier vit le temps d'un tour, puis il est supprimé.
 */
class ConfigMcpTemporaire
{
    public function __construct(
        private readonly string $dossierProjet,
        private readonly string $environnement,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(string): T $action reçoit le chemin du fichier
     *
     * @return T
     */
    public function avec(callable $action): mixed
    {
        $chemin = tempnam(sys_get_temp_dir(), 'vntp-mcp-');
        if (false === $chemin) {
            throw new \RuntimeException('Impossible de créer le fichier de configuration MCP temporaire.');
        }
        try {
            file_put_contents($chemin, json_encode($this->contenu(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $action($chemin);
        } finally {
            @unlink($chemin);
        }
    }

    /** @return array{mcpServers: array<string, array<string, mixed>>} */
    public function contenu(): array
    {
        return ['mcpServers' => [ClaudeCode::SERVEUR_MCP => [
            'command' => (new PhpExecutableFinder())->find(false) ?: 'php',
            'args' => [rtrim($this->dossierProjet, '/').'/bin/console', 'app:mcp:serveur', '--env='.$this->environnement],
        ]]];
    }
}
