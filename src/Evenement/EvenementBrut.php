<?php

declare(strict_types=1);

namespace App\Evenement;

/** Un événement tel que renvoyé par la source, avant enregistrement. */
final readonly class EvenementBrut
{
    public function __construct(
        public string $source,
        public string $idExterne,
        public string $titre,
        public TypeEvenement $type,
        public \DateTimeImmutable $date,
        public ?string $lieu = null,
        public ?string $url = null,
    ) {
    }
}
