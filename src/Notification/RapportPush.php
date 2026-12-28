<?php

declare(strict_types=1);

namespace App\Notification;

/** Le sort d'un envoi vers un abonnement : réussi, expiré (404/410 : l'abonnement est mort) ou échoué. */
final readonly class RapportPush
{
    public function __construct(
        public string $endpoint,
        public bool $reussi,
        public bool $expire = false,
        public string $raison = '',
    ) {
    }
}
