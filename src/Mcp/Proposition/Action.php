<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/** Noms des actions qu'un élément de proposition peut demander : un nom par écriture que l'appli sait appliquer. */
final class Action
{
    public const PROFIL_IDENTITE = 'profil.identite';
    public const PROFIL_ACCROCHE = 'profil.accroche';
    public const PROFIL_COMPETENCES = 'profil.competences';
    public const PROFIL_LANGUES = 'profil.langues';
    public const PROFIL_FORMATIONS = 'profil.formations';
    public const PROFIL_EXPERIENCE_AJOUTER = 'profil.experience.ajouter';
    public const PROFIL_EXPERIENCE_MODIFIER = 'profil.experience.modifier';
    public const RECHERCHE_CREER = 'recherche.creer';
    public const RECHERCHE_MODIFIER = 'recherche.modifier';
    public const CANDIDATURE_CREER = 'candidature.creer';
    public const CANDIDATURE_MODIFIER = 'candidature.modifier';
    public const ECHANGE_AJOUTER = 'echange.ajouter';
    public const METIER_CREER = 'metier.creer';
}
