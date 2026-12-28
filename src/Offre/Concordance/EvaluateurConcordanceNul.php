<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Offre\Offre;
use App\Recherche\Recherche;

/** Implémentation neutre (tests) : aucune concordance calculée, donc aucune offre écartée ni masquée à cause d'un score. */
final class EvaluateurConcordanceNul implements EvaluateurConcordance
{
    public function evaluer(Recherche $recherche, array $offres): void
    {
    }

    public function score(Recherche $recherche, Offre $offre): ?int
    {
        return null;
    }
}
