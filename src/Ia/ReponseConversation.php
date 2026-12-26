<?php

declare(strict_types=1);

namespace App\Ia;

/** Réponse d'un tour de discussion : le texte, et l'identifiant de session à reprendre au tour suivant (s'il y en a un). */
final readonly class ReponseConversation
{
    public function __construct(public string $texte, public ?string $session = null)
    {
    }
}
