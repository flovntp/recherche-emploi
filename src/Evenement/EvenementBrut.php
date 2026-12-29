<?php

declare(strict_types=1);

namespace App\Evenement;

use App\Donnees\TexteBorne;

/** Un événement tel que renvoyé par la source, avant enregistrement. */
final readonly class EvenementBrut
{
    /** Borné dès la réception : la recherche de l'événement et son enregistrement utilisent la même valeur. */
    public string $idExterne;

    public function __construct(
        public string $source,
        string $idExterne,
        public string $titre,
        public TypeEvenement $type,
        public \DateTimeImmutable $date,
        public ?string $lieu = null,
        public ?string $url = null,
    ) {
        $this->idExterne = TexteBorne::identifiant($idExterne);
    }
}
