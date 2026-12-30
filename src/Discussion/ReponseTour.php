<?php

declare(strict_types=1);

namespace App\Discussion;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** Ce qu'un tour a rapporté, à enregistrer dans la conversation. La session et l'empreinte ne valent que pour Claude. */
#[Exclude]
final readonly class ReponseTour
{
    public function __construct(
        public string $texte,
        public ?string $titre = null,
        public bool $avecSession = false,
        public ?string $session = null,
        public ?string $empreinte = null,
    ) {
    }
}
