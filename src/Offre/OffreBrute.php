<?php

declare(strict_types=1);

namespace App\Offre;

use App\Donnees\TexteBorne;

/** Une offre telle que renvoyée par une source, avant fusion et enregistrement. */
final readonly class OffreBrute
{
    /** Borné dès la réception : la recherche du lien et son enregistrement utilisent la même valeur. */
    public string $idExterne;

    public function __construct(
        public string $source,
        string $idExterne,
        public string $intitule,
        public ?string $entreprise = null,
        public ?string $lieu = null,
        public bool $remote = false,
        public ?string $contrat = null,
        public ?\DateTimeImmutable $publieeLe = null,
        public ?string $salaireTexte = null,
        public ?int $salaireMin = null,
        public ?int $salaireMax = null,
        public ?string $url = null,
        public ?string $description = null,
        public ?\DateTimeImmutable $expireLe = null,
        /** Texte entier de l'annonce (voir HtmlEnTexte), seulement si la source le donne. */
        public ?string $texteComplet = null,
        /** Devise du salaire (code ISO 4217, « CAD ») : les montants restent dans celle-ci ; null : inconnue. */
        public ?string $salaireDevise = null,
    ) {
        $this->idExterne = TexteBorne::identifiant($idExterne);
    }
}
