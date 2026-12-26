<?php

declare(strict_types=1);

namespace App\Assistant;

/** Une ligne de la liste de configuration (Réglages et écran « C'est prêt ») : étape, état et message éventuel. */
final readonly class LigneConfiguration
{
    public function __construct(
        public EtapeAssistant $etape,
        public StatutEtape $statut,
        public ?string $detail,
    ) {
    }
}
