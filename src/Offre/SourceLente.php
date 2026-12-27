<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\CritereRecherche;

/**
 * Source dont un appel dure plusieurs minutes (recherche par l'IA) : rechercher() ne se lance que dans la veille
 * planifiée. Ailleurs (requête web, guidage), ExecutionRecherche n'appelle que enCache().
 */
interface SourceLente extends SourceOffres
{
    /** Les offres déjà trouvées et gardées en cache pour ce critère, sans aucun appel ; toujours incomplet. */
    public function enCache(CritereRecherche $critere): ResultatSource;
}
