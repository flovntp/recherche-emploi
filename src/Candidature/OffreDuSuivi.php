<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Devise\SalaireAffiche;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\RegistreSources;

/** Ce qu'il faut à la carte d'offre pour s'afficher sur la page d'une candidature. */
final class OffreDuSuivi
{
    public function __construct(
        private readonly AnalyseConcordanceRepository $analyses,
        private readonly SalaireAffiche $salaires,
        private readonly RegistreSources $sources,
    ) {
    }

    /** @return array<string, mixed> offre, analyse, salaires (par id d'offre) et sources ; vides sans offre liée */
    public function variables(Candidature $candidature): array
    {
        $offre = $candidature->getOffre();
        if (null === $offre) {
            return ['offre' => null, 'analyse' => null, 'salaires' => [], 'sources' => []];
        }

        return [
            'offre' => $offre,
            'analyse' => $this->analyses->parOffres([$offre])[(int) $offre->getId()] ?? null,
            'salaires' => $this->salaires->textes([$offre]),
            'sources' => $this->sources->noms(),
        ];
    }
}
