<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\CritereRecherche;

/** Fournit chercher() à partir de rechercher() : la liste des offres, sans l'indicateur « complet ». */
trait ChercheLesOffres
{
    /** @return list<OffreBrute> */
    public function chercher(CritereRecherche $critere): array
    {
        return $this->rechercher($critere)->offres;
    }
}
