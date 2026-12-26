<?php

declare(strict_types=1);

namespace App\Profil;

/** Une adresse LinkedIn a été saisie : refusée avant tout appel réseau (l'interface propose alors l'export PDF). */
final class ErreurLinkedin extends ErreurProfil
{
    public function __construct()
    {
        parent::__construct(
            'LinkedIn n\'autorise pas la récupération automatique de profils : ce lien ne peut pas être lu. '
            .'Exportez plutôt votre profil en PDF (sur votre profil LinkedIn, Plus, puis Enregistrer au format PDF) et déposez le fichier.'
        );
    }
}
