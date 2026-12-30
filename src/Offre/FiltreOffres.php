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
    /** Identifiant d'une recherche : seulement les offres qu'elle a vues (adresse /offres?recherche=ID, hors formulaire). */
    public ?int $recherche = null;
    /** Masque les offres dont la concordance calculée est sous le seuil de la recherche (case proposée seulement avec un seuil). */
    public bool $masquerSousSeuil = false;
    /** Ordre de la liste : un choix d'affichage, pas un filtre (hors de nombreActifs()). */
    public TriOffres $tri = TriOffres::Ajout;

    /** Nombre de filtres ajoutés (pastille de l'icône filtre). « Masquer les expirées », cochée d'office, ne compte pas. */
    public function nombreActifs(): int
    {
        return count(array_filter([
            '' !== trim((string) $this->texte),
            '' !== (string) $this->source,
            '' !== (string) $this->contrat,
            '' !== (string) $this->lieu,
            $this->nouvellesSeulement,
            $this->ecartees,
            $this->masquerSousSeuil,
        ]));
    }
}
