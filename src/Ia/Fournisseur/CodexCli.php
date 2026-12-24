<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurCli;

/**
 * Codex CLI : `codex exec` (connexion ChatGPT faite une fois dans le terminal), prompt par stdin (« - »).
 * La réponse finale est lue dans le fichier de --output-last-message, plus fiable que la sortie console.
 */
final class CodexCli extends FournisseurCli
{
    private ?string $fichierReponse = null;

    public function identifiant(): string
    {
        return 'codex';
    }

    public function nom(): string
    {
        return 'Codex CLI';
    }

    protected function arguments(string $prompt): array
    {
        return [
            'exec', '--skip-git-repo-check', '--sandbox', 'read-only',
            '--output-last-message', (string) $this->fichierReponse, '-',
        ];
    }

    protected function obtenirTexte(string $prompt): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'codex-');
        if (false === $fichier) {
            throw ErreurFournisseur::reponseInvalide('fichier temporaire impossible à créer');
        }
        $this->fichierReponse = $fichier;
        try {
            $sortie = parent::obtenirTexte($prompt);
            $dernier = trim((string) file_get_contents($fichier));

            return '' !== $dernier ? $dernier : $sortie;
        } finally {
            @unlink($fichier);
            $this->fichierReponse = null;
        }
    }
}
