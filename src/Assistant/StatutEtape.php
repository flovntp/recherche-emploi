<?php

declare(strict_types=1);

namespace App\Assistant;

/** État d'une étape. Le libellé est écrit dans le nom accessible des pastilles : la couleur ne suffit jamais (R26). */
enum StatutEtape: string
{
    case AFaire = 'a_faire';
    case Faite = 'faite';
    case Passee = 'passee';
    case Erreur = 'erreur';
    case Bientot = 'bientot';

    public function libelle(): string
    {
        return match ($this) {
            self::AFaire => 'à faire',
            self::Faite => 'fait',
            self::Passee => 'passée',
            self::Erreur => 'en erreur',
            self::Bientot => 'bientôt disponible',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::AFaire => 'jaune',
            self::Faite => 'vert',
            self::Passee, self::Bientot => 'gris',
            self::Erreur => 'rouge',
        };
    }

    /** Fait ou passée : l'étape ne bloque plus la configuration. */
    public function termine(): bool
    {
        return self::Faite === $this || self::Passee === $this;
    }

    /** Ce que l'utilisateur peut faire ensuite depuis la liste de configuration. */
    public function actionLibelle(): ?string
    {
        return match ($this) {
            self::AFaire => 'Commencer',
            self::Passee, self::Erreur => 'Reprendre',
            self::Faite => 'Revoir',
            self::Bientot => null,
        };
    }
}
