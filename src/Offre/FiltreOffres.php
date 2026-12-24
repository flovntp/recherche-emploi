<?php

declare(strict_types=1);

namespace App\Offre;

/** Les filtres de la liste des offres (formulaire GET). */
final class FiltreOffres
{
    public const LIEU_REMOTE = 'remote';
    public const LIEU_ZONE = 'zone';

    public ?string $texte = null;
    public ?string $source = null;
    public ?string $contrat = null;
    /** @var ''|'remote'|'zone'|null */
    public ?string $lieu = null;
    public bool $nouvellesSeulement = false;
    public bool $masquerExpirees = true;
    /** Affiche uniquement les offres écartées (pour les rétablir) ; sinon elles sont masquées. */
    public bool $ecartees = false;
}
