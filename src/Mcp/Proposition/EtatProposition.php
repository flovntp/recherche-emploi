<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/** Une proposition passe une seule fois de « en attente » à « appliquée » ou « annulée ». */
enum EtatProposition: string
{
    case EnAttente = 'en_attente';
    case Appliquee = 'appliquee';
    case Annulee = 'annulee';
}
