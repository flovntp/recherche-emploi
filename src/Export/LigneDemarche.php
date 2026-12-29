<?php

declare(strict_types=1);

namespace App\Export;

/**
 * Une démarche exportée. Le fichier est remis à un tiers : ni notes, ni rémunération,
 * ni historique des échanges, ni nom du CV n'ont leur place ici.
 */
final readonly class LigneDemarche
{
    public function __construct(
        public RubriqueExport $rubrique,
        public \DateTimeImmutable $date,
        public bool $avecHeure,
        public ?string $entreprise,
        public string $intitule,
        public string $statut,
        public ?string $lieu = null,
        public ?string $contact = null,
        public ?string $source = null,
        public ?string $lien = null,
        public bool $aVenir = false,
    ) {
    }
}
