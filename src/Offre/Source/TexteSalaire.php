<?php

declare(strict_types=1);

namespace App\Offre\Source;

/** Met en forme une fourchette de salaire annuel reçue d'une source. */
final class TexteSalaire
{
    /** « 52 000 – 60 000 » ou « 52 000 » ; null si aucun montant. */
    public static function montants(?int $min, ?int $max): ?string
    {
        if (null === $min && null === $max) {
            return null;
        }
        $format = static fn (int $n): string => number_format($n, 0, ',', "\u{202F}");

        return $min === $max || null === $max || null === $min ? $format($min ?? $max ?? 0) : $format($min).' – '.$format($max);
    }

    /** Entier strictement positif, ou null. */
    public static function entier(mixed $valeur): ?int
    {
        return is_numeric($valeur) && (float) $valeur > 0 ? (int) round((float) $valeur) : null;
    }

    /** « 52 000 – 60 000 EUR/an », ou null si aucun montant. */
    public static function annuel(?int $min, ?int $max, ?string $devise): ?string
    {
        $montants = self::montants($min, $max);

        return null === $montants ? null : trim($montants.' '.($devise ?? '')).'/an';
    }
}
