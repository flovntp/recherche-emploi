<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Candidature\Candidature;
use App\Candidature\ConditionsCandidature;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/** Tableau de suivi (R15) : entreprise, intitulé et conditions dans la première cellule, puis les infos de suivi. */
#[AsTwigComponent]
final class TableauCandidatures
{
    /** @var list<Candidature> */
    public array $candidatures = [];
    public \DateTimeImmutable $maintenant;

    public function __construct(private readonly ConditionsCandidature $conditions)
    {
    }

    /** « Freelance · Temps plein · 510 €/j », vide si on ne sait rien. */
    public function conditions(Candidature $candidature): string
    {
        return $this->conditions->texte($candidature);
    }
}
