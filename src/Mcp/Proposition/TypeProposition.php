<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/** Quel outil d'écriture a déposé la proposition. */
enum TypeProposition: string
{
    case Profil = 'profil';
    case Recherche = 'recherche';
    case Candidature = 'candidature';
    case MiseAJourCandidature = 'mise_a_jour_candidature';
    case Echange = 'echange';
    case Metier = 'metier';
}
