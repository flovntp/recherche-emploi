<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Offre\ChercheLesOffres;
use App\Offre\ErreurSource;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;

/** Fausse source d'offres : une offre fictive par intitulé cherché, ou une erreur préparée. Aucun réseau. */
final class SourceFactice implements SourceOffres
{
    use ChercheLesOffres;

    /** @var list<string> */
    public array $intitulesCherches = [];

    public function __construct(private readonly string $identifiant = 'adzuna', private readonly ?string $erreur = null)
    {
    }

    public function identifiant(): string
    {
        return $this->identifiant;
    }

    public function nom(): string
    {
        return 'Source fictive';
    }

    public function estConfiguree(): bool
    {
        return true;
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return true;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        if (null !== $this->erreur) {
            throw new ErreurSource($this->erreur);
        }
        $this->intitulesCherches[] = $critere->intitule;

        return new ResultatSource([BaseDeDonneesTestCase::brute($this->identifiant, md5($critere->intitule), $critere->intitule, 'Entreprise Exemple')]);
    }
}
