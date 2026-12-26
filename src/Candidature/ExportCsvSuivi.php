<?php

declare(strict_types=1);

namespace App\Candidature;

/** Export du suivi pour Excel en français : UTF-8 avec BOM, séparateur « ; », fin de ligne CRLF. */
final class ExportCsvSuivi
{
    public const BOM = "\xEF\xBB\xBF";
    public const SEPARATEUR = ';';
    public const NOM_FICHIER = 'suivi-candidatures.csv';
    private const ENTETES = [
        'Entreprise', 'Intitulé', 'Lien', 'Source', 'Date d\'envoi', 'Statut', 'Relance prévue', 'Date d\'entretien',
        'Contact', 'Localisation / télétravail', 'Rémunération brute mensuelle (€)', 'Version du CV', 'Notes',
    ];
    /** Débuts qu'Excel interpréterait comme une formule : on les neutralise par une apostrophe. */
    private const DEBUTS_FORMULE = ['=', '+', '-', '@', "\t", "\r"];

    /** @param iterable<Candidature> $candidatures */
    public static function contenu(iterable $candidatures): string
    {
        $lignes = [self::ligne(self::ENTETES)];
        foreach ($candidatures as $c) {
            $lignes[] = self::ligne([
                $c->getEntreprise(), $c->getIntitule(), $c->getLien(), $c->getSource(),
                $c->getDateEnvoi()?->format('d/m/Y'), $c->getStatut()->value, $c->getRelancePrevue()?->format('d/m/Y'),
                $c->getDateEntretien()?->format('d/m/Y H:i'), $c->getContact(), $c->getLocalisation(),
                null === $c->getRemunerationMensuelle() ? null : (string) $c->getRemunerationMensuelle(),
                $c->getNomCv(), $c->getNotes(),
            ]);
        }

        return self::BOM.implode("\r\n", $lignes)."\r\n";
    }

    /** @param list<?string> $champs */
    private static function ligne(array $champs): string
    {
        return implode(self::SEPARATEUR, array_map(self::champ(...), $champs));
    }

    private static function champ(?string $valeur): string
    {
        $valeur = (string) $valeur;
        if ('' !== $valeur && in_array($valeur[0], self::DEBUTS_FORMULE, true) && !is_numeric($valeur)) {
            $valeur = "'".$valeur;
        }
        if (1 === preg_match('/[;"\r\n]/', $valeur)) {
            return '"'.str_replace('"', '""', $valeur).'"';
        }

        return $valeur;
    }
}
