<?php

declare(strict_types=1);

namespace App\Notification;

/** Bilan d'une diffusion : abonnements atteints, supprimés (expirés) et en échec. */
final readonly class ResultatEnvoi
{
    public function __construct(
        public int $reussis = 0,
        public int $supprimes = 0,
        public int $echecs = 0,
    ) {
    }
}
