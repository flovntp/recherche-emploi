<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurCli;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Codex CLI : `codex exec` (connexion ChatGPT faite une fois dans le terminal), prompt par stdin (« - »).
 * La réponse finale est lue dans le fichier de --output-last-message, plus fiable que la sortie console.
 *
 * Le prompt contient des annonces venues d'Internet, qui peuvent être piégées : l'appli n'attend de Codex
 * que du texte. L'appel lui retire donc le shell, le web, la lecture d'images et les connecteurs du compte,
 * ignore la configuration et les règles locales, et le place dans un dossier vide, propre à l'appel.
 */
final class CodexCli extends FournisseurCli
{
    private const DURCISSEMENT = [
        '--sandbox', 'read-only', '--ephemeral', '--ignore-user-config', '--ignore-rules',
        '--disable', 'shell_tool', '--disable', 'unified_exec', '--disable', 'apps', '--disable', 'plugins',
        '--disable', 'view_image', '--disable', 'browser_use', '--disable', 'computer_use',
        '--disable', 'image_generation', '--disable', 'hooks', '-c', 'web_search="disabled"',
    ];

    private ?string $fichierReponse = null;

    private ?string $dossierTravail = null;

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
            'exec', '--skip-git-repo-check', ...self::DURCISSEMENT,
            '-C', (string) $this->dossierTravail,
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
            $this->dossierTravail = $this->creerDossierVide();
            $sortie = parent::obtenirTexte($prompt);
            $dernier = trim((string) file_get_contents($fichier));

            return '' !== $dernier ? $dernier : $sortie;
        } finally {
            (new Filesystem())->remove(array_filter([$fichier, $this->dossierTravail]));
            $this->fichierReponse = null;
            $this->dossierTravail = null;
        }
    }

    /** Dossier neuf et vide : mkdir() échoue s'il existe déjà. */
    private function creerDossierVide(): string
    {
        $dossier = sys_get_temp_dir().'/codex-travail-'.bin2hex(random_bytes(8));
        if (!@mkdir($dossier, 0o700)) {
            throw ErreurFournisseur::reponseInvalide('dossier temporaire impossible à créer');
        }

        return $dossier;
    }
}
