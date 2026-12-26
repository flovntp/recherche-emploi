<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/** État d'un élément cochable d'une proposition groupée. */
enum EtatElement: string
{
    case EnAttente = 'en_attente';
    case Appliquee = 'appliquee';
    /** Non coché, ou proposition annulée : rien n'est modifié. */
    case Ecarte = 'ecarte';
    case Echec = 'echec';
}
