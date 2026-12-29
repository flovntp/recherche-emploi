<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/** La partie d'une variante que l'on refait seule, sans toucher à l'autre. */
enum PartieVariante: string
{
    case Cv = 'cv';
    case Lettre = 'lettre';
}
