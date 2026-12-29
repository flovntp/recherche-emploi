<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Environnement d'une CLI d'IA isolée. Process transmet tout celui de l'appli (clés, base de données) : seules les
 * variables de la liste permise passent, avec celles que l'adaptateur ajoute lui-même.
 */
final class EnvironnementIsole
{
    private const PERMIS = [
        // Système, langue et dossiers temporaires.
        'PATH', 'HOME', 'USER', 'LOGNAME', 'SHELL', 'TERM', 'LANG', 'LANGUAGE', 'TZ', 'TMPDIR', 'TMP', 'TEMP',
        // Réseau (HTTP_PROXY est traité à part) et certificats.
        'HTTPS_PROXY', 'NO_PROXY', 'ALL_PROXY', 'SSL_CERT_FILE', 'SSL_CERT_DIR', 'NODE_EXTRA_CA_CERTS',
        // Dossiers de configuration des CLI.
        'CLAUDE_CONFIG_DIR', 'CODEX_HOME', 'GEMINI_CLI_HOME', 'VIBE_HOME',
        // Connexions aux IA que la personne aurait réglées elle-même.
        'ANTHROPIC_API_KEY', 'ANTHROPIC_AUTH_TOKEN', 'ANTHROPIC_BASE_URL', 'OPENAI_API_KEY', 'CODEX_API_KEY',
        'GEMINI_API_KEY', 'GOOGLE_API_KEY', 'GOOGLE_CLOUD_PROJECT', 'GOOGLE_CLOUD_LOCATION',
        'GOOGLE_GENAI_USE_VERTEXAI', 'GOOGLE_APPLICATION_CREDENTIALS',
        // Windows.
        'SYSTEMROOT', 'COMSPEC', 'PATHEXT', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA',
    ];

    private const PREFIXES_PERMIS = ['LC_', 'XDG_'];

    /**
     * $env, complété par false (Process retire alors la variable) pour chaque variable présente qui n'est pas permise.
     *
     * @param array<string, string> $env variables ajoutées, toujours gardées
     *
     * @return array<string, string|false>
     */
    public static function pour(array $env): array
    {
        foreach (array_keys(getenv() + $_SERVER + $_ENV) as $nom) {
            if (!self::permise((string) $nom)) {
                $env += [$nom => false];
            }
        }

        return $env;
    }

    private static function permise(string $nom): bool
    {
        if ('http_proxy' === $nom) {
            return true;
        }
        $majuscules = strtoupper($nom);
        // Faille « httpoxy » : un en-tête « Proxy: » d'une requête web devient HTTP_PROXY. Seule la variable
        // du système (getenv local) est crue.
        if ('HTTP_PROXY' === $majuscules) {
            return false !== getenv('HTTP_PROXY', true);
        }
        foreach (self::PREFIXES_PERMIS as $prefixe) {
            if (str_starts_with($majuscules, $prefixe)) {
                return true;
            }
        }

        return in_array($majuscules, self::PERMIS, true);
    }
}
