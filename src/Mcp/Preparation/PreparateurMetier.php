<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\ErreurBibliotheque;
use App\Mcp\Proposition\Action;
use App\Mcp\Proposition\ElementProposition;

/** Vérifie le libellé d'un nouveau métier ; le CV de base est généré par l'appli, après confirmation. */
class PreparateurMetier
{
    public function __construct(private readonly BibliothequeCv $bibliotheque)
    {
    }

    /** @throws ErreurBibliotheque libellé vide, trop long ou déjà utilisé */
    public function creation(string $libelle): ElementProposition
    {
        $libelle = $this->bibliotheque->libelleValide($libelle);

        return new ElementProposition(
            Action::METIER_CREER,
            'Créer le métier « '.$libelle.' » dans la bibliothèque (son CV de base sera généré par l\'appli après confirmation)',
            ['libelle' => $libelle],
            [['champ' => 'Métier', 'avant' => null, 'apres' => $libelle]],
        );
    }
}
