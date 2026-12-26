<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Configuration\CoffreSecrets;
use App\Ia\ExtracteurJson;
use App\Ia\FournisseurCli;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\ValidateurSchema;

/** Mistral Vibe : `vibe -p <prompt> --output json`, clé MISTRAL_API_KEY. Le prompt passe en argument (tableau, sans shell). */
final class MistralVibe extends FournisseurCli
{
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
        return 'vibe';
    }

    public function nom(): string
    {
        return 'Mistral Vibe';
    }

    protected function arguments(string $prompt): array
    {
        return ['-p', $prompt, '--output', 'json'];
    }

    protected function entree(string $prompt): string
    {
        return '';
    }

    protected function environnement(): array
    {
        $cle = $this->coffre->lire(CoffreSecrets::MISTRAL_API_KEY);

        return null === $cle ? [] : [CoffreSecrets::MISTRAL_API_KEY => $cle];
    }

    protected function sansSecret(string $texte): string
    {
        return $this->coffre->masquer($texte);
    }

    /** La sortie `--output json` est une liste de messages : on garde le dernier message de l'assistant. */
    protected function extraireTexte(string $sortie): string
    {
        $messages = $this->decoderEnveloppe($sortie);
        if (null === $messages || !array_is_list($messages)) {
            return $sortie;
        }
        foreach (array_reverse($messages) as $message) {
            if (is_array($message) && 'assistant' === ($message['role'] ?? null) && is_string($message['content'] ?? null)) {
                return $message['content'];
            }
        }

        return $sortie;
    }
}
