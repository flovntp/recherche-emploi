<?php

declare(strict_types=1);

namespace App\FranceTravail;

use App\Offre\ErreurSource;

/** France Travail a refusé le droit demandé (scope) : les identifiants sont bons, mais l'API n'est pas accordée à l'application. */
final class DroitNonAccorde extends ErreurSource
{
}
