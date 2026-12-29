<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Export\EcritureCsv;

/** Export du suivi pour Excel en français (format : {@see EcritureCsv}). */
final class ExportCsvSuivi
{
    public const BOM = EcritureCsv::BOM;
    public const SEPARATEUR = EcritureCsv::SEPARATEUR;
    public const NOM_FICHIER = 'suivi-candidatures.csv';
    private const ENTETES = [
        'Entreprise', 'Intitulé', 'Lien', 'Source', 'Date d\'envoi', 'Statut', 'Relance prévue', 'Date d\'entretien',
        'Contact', 'Localisation / télétravail', 'Rémunération brute mensuelle (€)', 'Version du CV', 'Notes',
    ];

    /** @param iterable<Candidature> $candidatures */
    public static function contenu(iterable $candidatures): string
    {
        $lignes = [];
        foreach ($candidatures as $c) {
            $lignes[] = [
                $c->getEntreprise(), $c->getIntitule(), $c->getLien(), $c->getSource(),
                $c->getDateEnvoi()?->format('d/m/Y'), $c->getStatut()->value, $c->getRelancePrevue()?->format('d/m/Y'),
                $c->getDateEntretien()?->format('d/m/Y H:i'), $c->getContact(), $c->getLocalisation(),
                null === $c->getRemunerationMensuelle() ? null : (string) $c->getRemunerationMensuelle(),
                $c->getNomCv(), $c->getNotes(),
            ];
        }

        return EcritureCsv::document(self::ENTETES, $lignes);
    }
}
