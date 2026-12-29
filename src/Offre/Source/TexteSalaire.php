<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\Offre;

/** Met en forme une fourchette de salaire annuel reçue d'une source. */
final class TexteSalaire
{
    /** Période d'un salaire (salaryPeriod de Himalayas) → multiplicateur vers l'année (35 h × 52 semaines, 218 jours travaillés). */
    private const FACTEURS_ANNUELS = ['hourly' => 1820, 'daily' => 218, 'weekly' => 52, 'monthly' => 12];
    private const UNITES = ['hourly' => 'heure', 'daily' => 'jour', 'weekly' => 'semaine', 'monthly' => 'mois'];

    /** Montant ramené à l'année d'après sa période (annuelle si inconnue), ou null. */
    public static function versAnnuel(mixed $montant, ?string $periode): ?int
    {
        return is_numeric($montant) ? self::entier((float) $montant * (self::FACTEURS_ANNUELS[$periode ?? ''] ?? 1)) : null;
    }

    /** « 35 – 50 USD/heure (≈ 63 700 – 91 000 USD/an) » pour une période non annuelle, sinon comme annuel(). */
    public static function depuisPeriode(mixed $min, mixed $max, ?string $devise, ?string $periode): ?string
    {
        $annuel = self::annuel(self::versAnnuel($min, $periode), self::versAnnuel($max, $periode), $devise);
        $unite = self::UNITES[$periode ?? ''] ?? null;
        if (null === $annuel || null === $unite) {
            return $annuel;
        }

        return sprintf('%s/%s (≈ %s)', trim(self::montants(self::entier($min), self::entier($max)).' '.($devise ?? '')), $unite, $annuel);
    }

    /** « 52 000 – 60 000 » ou « 52 000 » ; null si aucun montant. */
    public static function montants(?int $min, ?int $max): ?string
    {
        if (null === $min && null === $max) {
            return null;
        }
        $format = static fn (int $n): string => number_format($n, 0, ',', "\u{202F}");

        return $min === $max || null === $max || null === $min ? $format($min ?? $max ?? 0) : $format($min).' – '.$format($max);
    }

    /** Entier strictement positif et enregistrable (au plus Offre::MONTANT_MAX), ou null. */
    public static function entier(mixed $valeur): ?int
    {
        return is_numeric($valeur) && (float) $valeur > 0 && (float) $valeur <= Offre::MONTANT_MAX ? (int) round((float) $valeur) : null;
    }

    /** Code de devise ISO à trois lettres, en majuscules, ou null. */
    public static function devise(mixed $valeur): ?string
    {
        return is_string($valeur) && 1 === preg_match('/^\s*([a-z]{3})\s*$/i', $valeur, $code) ? strtoupper($code[1]) : null;
    }

    /** « 52 000 – 60 000 EUR/an », ou null si aucun montant. */
    public static function annuel(?int $min, ?int $max, ?string $devise): ?string
    {
        $montants = self::montants($min, $max);

        return null === $montants ? null : trim($montants.' '.($devise ?? '')).'/an';
    }
}
