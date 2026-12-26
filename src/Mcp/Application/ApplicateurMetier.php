<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Bibliotheque\BibliothequeCv;
use App\Ia\ErreurFournisseur;
use App\Mcp\Proposition\Action;

/** Crée le métier puis lance la génération de son CV de base (l'appli, jamais le client MCP). */
class ApplicateurMetier implements ApplicateurAction
{
    public function __construct(private readonly BibliothequeCv $bibliotheque)
    {
    }

    public function supporte(string $action): bool
    {
        return Action::METIER_CREER === $action;
    }

    public function appliquer(string $action, array $donnees): string
    {
        $libelle = (string) ($donnees['libelle'] ?? '');
        try {
            $metier = $this->bibliotheque->creerMetier($libelle);
        } catch (ErreurFournisseur) {
            // Le métier est créé sans CV de base : « Réessayer » dans la bibliothèque relance la génération.
            return sprintf('Métier « %s » créé, mais la génération de son CV de base a échoué : réessayez depuis la bibliothèque.', $libelle);
        }

        return sprintf('Métier « %s » créé avec son CV de base.', $metier->getLibelle());
    }
}
