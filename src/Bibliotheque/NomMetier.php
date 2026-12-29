<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/** Le nom de métier proposé d'après l'intitulé d'une annonce. */
final class NomMetier
{
    /** Mentions « H/F », « (F/H) », « (H/F/X) », « M/W/D », « H-F »… ; « C/C++ » n'en est pas une. */
    private const GENRE = '~[(\[]?(?<![\p{L}\p{N}])(?:[HF]\s*-\s*[HF]|(?:NB|[HFMWXDN])(?:\s*[/|]\s*(?:NB|[HFMWXDN]))+)(?![\p{L}\p{N}+#])[)\]]?~iu';

    public static function depuisIntitule(string $intitule): string
    {
        $nom = (string) preg_replace([self::GENRE, '~[(\[]\s*[)\]]~u'], ' ', $intitule);
        $nom = self::reduire($nom);
        // Séparateurs restés côte à côte, puis en début et en fin (« .NET », « C++ » et « C# » restent entiers).
        $nom = (string) preg_replace('~( [-–—|])(?: [-–—|])+(?= )~u', '$1', $nom);
        $nom = (string) preg_replace('~^[\s\-–—|,;:/]+|[\s\-–—|,;:./!?(\[*]+$~u', '', $nom);

        return self::tronquer('' === $nom ? self::reduire($intitule) : $nom);
    }

    private static function reduire(string $texte): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', $texte));
    }

    private static function tronquer(string $nom): string
    {
        return rtrim(mb_substr($nom, 0, BibliothequeCv::LIBELLE_MAX));
    }
}
