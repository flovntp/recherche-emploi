<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Ia\FournisseurCli;

/**
 * Gemini CLI : `gemini -p`, connexion Google faite une fois dans le terminal ; le prompt arrive par stdin.
 * Il contient des annonces qui peuvent être piégées : la politique jointe retire tous les outils, et aucune extension
 * n'est chargée. --skip-trust : sans lui, Gemini refuse de démarrer dans un dossier qu'il ne connaît pas.
 */
final class GeminiCli extends FournisseurCli
{
    public const POLITIQUE = __DIR__.'/../../../config/ia/gemini-sans-outil.toml';

    private const CONSIGNE = 'Suis les instructions reçues sur l\'entrée standard.';

    public function identifiant(): string
    {
        return 'gemini';
    }

    public function nom(): string
    {
        return 'Gemini CLI';
    }

    protected function arguments(string $prompt): array
    {
        return ['-p', self::CONSIGNE, '--output-format', 'json', '--policy', self::POLITIQUE, '--extensions', 'none', '--skip-trust'];
    }

    protected function extraireTexte(string $sortie): string
    {
        $enveloppe = $this->decoderEnveloppe($sortie);

        return is_string($enveloppe['response'] ?? null) ? $enveloppe['response'] : $sortie;
    }
}
