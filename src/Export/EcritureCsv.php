<?php

declare(strict_types=1);

namespace App\Export;

/** CSV pour Excel en français : UTF-8 avec BOM, séparateur « ; », fin de ligne CRLF, formules neutralisées. */
final class EcritureCsv
{
    public const BOM = "\xEF\xBB\xBF";
    public const SEPARATEUR = ';';
    private const FIN_LIGNE = "\r\n";
    /** Débuts qu'Excel interpréterait comme une formule : on les neutralise par une apostrophe. */
    private const DEBUTS_FORMULE = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param list<string>            $entetes
     * @param iterable<list<?string>> $lignes
     */
    public static function document(array $entetes, iterable $lignes): string
    {
        $texte = self::BOM.self::ligne($entetes).self::FIN_LIGNE;
        foreach ($lignes as $champs) {
            $texte .= self::ligne($champs).self::FIN_LIGNE;
        }

        return $texte;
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
