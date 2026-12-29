<?php

declare(strict_types=1);

namespace App\Export;

/** Le récapitulatif des démarches au format CSV. */
final class ExportCsvDemarches
{
    private const ENTETES = ['Rubrique', 'Date', 'Entreprise', 'Intitulé', 'Statut', 'Lieu', 'Contact', 'Source', 'Lien'];

    public static function contenu(Recapitulatif $r): string
    {
        return EcritureCsv::document(self::ENTETES, array_map(self::champs(...), $r->lignes()));
    }

    /** @return list<?string> */
    private static function champs(LigneDemarche $l): array
    {
        return [
            $l->rubrique->libelle(), $l->date->format($l->avecHeure ? 'd/m/Y H:i' : 'd/m/Y'), $l->entreprise,
            $l->intitule, $l->statut, $l->lieu, $l->contact, $l->source, $l->lien,
        ];
    }
}
