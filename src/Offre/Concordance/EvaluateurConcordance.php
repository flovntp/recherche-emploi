<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Offre\Offre;
use App\Recherche\Recherche;

/**
 * Concordance entre une offre et le profil (score de 0 à 100). L'implémentation du service (alias) est
 * EvaluateurConcordanceIa ; EvaluateurConcordanceNul ne calcule rien (tests). Règle : un score nul (non calculé) ne fait jamais écarter une offre.
 */
interface EvaluateurConcordance
{
    /**
     * Calcule et garde le score des offres nouvelles d'un passage, avant le filtrage et la notification.
     * Ne doit pas lever d'exception pour une panne de l'IA : l'offre reste alors sans score.
     *
     * @param list<Offre> $offres
     */
    public function evaluer(Recherche $recherche, array $offres): void;

    /** Le score déjà calculé de cette offre pour cette recherche, ou null s'il ne l'est pas (encore). */
    public function score(Recherche $recherche, Offre $offre): ?int;
}
