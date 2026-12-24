<?php

declare(strict_types=1);

namespace App\Ia\Fournisseur;

use App\Ia\ErreurFournisseur;
use App\Ia\ExtracteurJson;
use App\Ia\FournisseurCli;
use App\Ia\LanceurProcessus;
use App\Ia\ReglagesIa;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;

/** Claude Code : `claude -p --output-format json`, jeton CLAUDE_CODE_OAUTH_TOKEN (obtenu par `claude setup-token`). */
final class ClaudeCode extends FournisseurCli
{
    public function __construct(
        LanceurProcessus $lanceur,
        ReglagesIa $reglages,
        ExtracteurJson $extracteur,
        ValidateurSchema $validateur,
        string $binaireParDefaut,
        private readonly ?string $jeton = null,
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
        return null === $this->jeton || '' === $this->jeton ? [] : ['CLAUDE_CODE_OAUTH_TOKEN' => $this->jeton];
    }

    /** En cas d'échec, `claude` écrit l'erreur lisible dans l'enveloppe JSON de la sortie standard. */
    protected function verifierSortie(SortieCommande $sortie): void
    {
        $enveloppe = $sortie->reussie() ? null : $this->decoderEnveloppe($sortie->sortie);
        if (is_string($enveloppe['result'] ?? null)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $enveloppe['result']);
        }
        parent::verifierSortie($sortie);
    }

    protected function extraireTexte(string $sortie): string
    {
        $enveloppe = $this->decoderEnveloppe($sortie);
        if (null === $enveloppe || !isset($enveloppe['result']) || !is_string($enveloppe['result'])) {
            return $sortie;
        }
        if (true === ($enveloppe['is_error'] ?? false)) {
            throw ErreurFournisseur::nonConnecte($this->nom(), $enveloppe['result']);
        }

        return $enveloppe['result'];
    }
}
