<?php

declare(strict_types=1);

namespace App\Offre;

/** Repère le télétravail dans un texte d'annonce (pour les sources sans filtre « remote » fiable). */
final class DetecteurTeletravail
{
    private const MOTIF = '/t[ée]l[ée]travail|full[\s-]?remote|100\s?%\s?remote|\bremote\b|\bà distance\b/iu';

    public static function dans(string ...$textes): bool
    {
        return 1 === preg_match(self::MOTIF, implode(' ', $textes));
    }
}
