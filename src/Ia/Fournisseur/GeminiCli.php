<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Ia\FournisseurCli;

/** Gemini CLI : `gemini -p`, connexion Google faite une fois dans le terminal ; le prompt arrive par stdin. */
final class GeminiCli extends FournisseurCli
{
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
        return ['-p', self::CONSIGNE, '--output-format', 'json'];
    }

    protected function extraireTexte(string $sortie): string
    {
        $enveloppe = $this->decoderEnveloppe($sortie);

        return is_string($enveloppe['response'] ?? null) ? $enveloppe['response'] : $sortie;
    }
}
