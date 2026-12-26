<?php

declare(strict_types=1);

namespace App\Discussion;

/** Ce qu'est une ligne du fil de discussion. */
enum RoleMessage: string
{
    case Utilisateur = 'utilisateur';
    /** CV déposé (le texte du CV n'est jamais conservé : seul le nom du fichier). */
    case Cv = 'cv';
    case Assistant = 'assistant';
    /** Carte « Je vais noter… » : `propositionId` désigne la proposition affichée. */
    case Proposition = 'proposition';
    /** Fournisseur non connecté ou programme introuvable (lien vers Réglages). */
    case Erreur = 'erreur';
    case Delai = 'delai';
    /** Information de l'appli (CV refusé, proposition déjà traitée) : ni l'utilisateur ni l'IA. */
    case Information = 'information';
    /** Message de l'utilisateur masqué parce qu'il ressemblait à une clé (R46) : seul ce constat est conservé, avec un renvoi vers Réglages. */
    case Secret = 'secret';

    public function estErreur(): bool
    {
        return self::Erreur === $this || self::Delai === $this;
    }
}
