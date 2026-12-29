<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Candidature\Candidature;
use App\Candidature\ConditionsCandidature;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\Offre;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Tableau de suivi (R15) : entreprise, intitulé et conditions dans la première cellule, puis les infos de suivi.
 * La concordance de l'offre liée est seulement lue en base : aucun calcul par l'IA ici.
 */
#[AsTwigComponent]
final class TableauCandidatures
{
    /** @var list<Candidature> */
    public array $candidatures = [];
    public \DateTimeImmutable $maintenant;

    /** @var array<int, AnalyseConcordance>|null par identifiant d'offre, lues en une seule requête */
    private ?array $analyses = null;

    public function __construct(
        private readonly ConditionsCandidature $conditions,
        private readonly AnalyseConcordanceRepository $concordances,
    ) {
    }

    /** « Freelance · Temps plein · 510 €/j », vide si on ne sait rien. */
    public function conditions(Candidature $candidature): string
    {
        return $this->conditions->texte($candidature);
    }

    /** Concordance de l'offre liée ; null sans offre ou si elle n'est pas encore calculée. */
    public function analyse(Candidature $candidature): ?AnalyseConcordance
    {
        $offre = $candidature->getOffre();
        if (null === $offre) {
            return null;
        }
        $this->analyses ??= $this->concordances->parOffres(array_values(array_filter(array_map(static fn (Candidature $c): ?Offre => $c->getOffre(), $this->candidatures))));

        return $this->analyses[$offre->getId()] ?? null;
    }
}
