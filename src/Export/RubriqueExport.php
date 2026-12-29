<?php

declare(strict_types=1);

namespace App\Export;

/** Famille de démarches que l'on peut exporter ; l'ordre des cas est celui des fichiers. */
enum RubriqueExport: string
{
    case Candidatures = 'candidatures';
    case Relances = 'relances';
    case Entretiens = 'entretiens';
    case Evenements = 'evenements';

    public function libelle(): string
    {
        return match ($this) {
            self::Candidatures => 'Candidatures envoyées',
            self::Relances => 'Relances prévues',
            self::Entretiens => 'Entretiens',
            self::Evenements => 'Événements suivis',
        };
    }
}
