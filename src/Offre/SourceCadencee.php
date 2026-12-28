<?php

declare(strict_types=1);

namespace App\Offre;

use App\Recherche\CritereRecherche;

/**
 * Source qui a sa propre cadence par critère (quota d'appels, appel long) : à chaque passage, ExecutionRecherche ne
 * l'interroge que si elle est due pour ce critère, sinon il lit son cache, qui ne coûte rien. Les sources sans cadence
 * propre (Himalayas, Jobicy, Remotive) suivent la fréquence globale des Réglages.
 */
interface SourceCadencee extends SourceOffres
{
    /** Cette source peut-elle, et doit-elle, être réinterrogée pour ce critère maintenant ? */
    public function due(CritereRecherche $critere): bool;

    /** Les offres déjà trouvées et gardées en cache pour ce critère, sans aucun appel ; toujours incomplet. */
    public function enCache(CritereRecherche $critere): ResultatSource;
}
