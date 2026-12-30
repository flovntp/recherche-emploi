<?php

declare(strict_types=1);

namespace App\Offre;

/** Les ordres proposés pour la liste des offres. */
enum TriOffres: string
{
    case Ajout = 'ajout';
    case Annonce = 'annonce';
    case Salaire = 'salaire';

    public function libelle(): string
    {
        return match ($this) {
            self::Ajout => 'Date d\'ajout',
            self::Annonce => 'Date de l\'annonce',
            self::Salaire => 'Salaire',
        };
    }
}
