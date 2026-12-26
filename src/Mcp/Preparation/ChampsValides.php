<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Mcp\ErreurMcp;

/**
 * Validation des champs reçus d'un outil. Convention : null = champ absent (inchangé) ; texte vide = champ à effacer.
 * Chaque erreur dit quel champ est en cause et ce qui est attendu.
 */
final class ChampsValides
{
    public const FORMAT_DATE = 'Y-m-d';
    public const FORMAT_DATE_HEURE = 'Y-m-d H:i';

    public static function texte(?string $valeur, string $champ, int $max): ?string
    {
        if (null === $valeur) {
            return null;
        }
        $valeur = trim($valeur);
        if (mb_strlen($valeur) > $max) {
            throw new ErreurMcp(sprintf('« %s » est trop long : %d caractères au plus (reçu : %d).', $champ, $max, mb_strlen($valeur)));
        }

        return $valeur;
    }

    public static function entier(?int $valeur, string $champ, int $min, int $max): ?int
    {
        if (null !== $valeur && ($valeur < $min || $valeur > $max)) {
            throw new ErreurMcp(sprintf('« %s » doit être compris entre %d et %d (reçu : %d).', $champ, $min, $max, $valeur));
        }

        return $valeur;
    }

    /** @return string|null date au format AAAA-MM-JJ (vide : effacer) */
    public static function date(?string $valeur, string $champ): ?string
    {
        if (null === $valeur || '' === trim($valeur)) {
            return null === $valeur ? null : '';
        }

        return self::analyser(trim($valeur), [self::FORMAT_DATE], $champ, 'AAAA-MM-JJ, par exemple 2026-12-24')->format(self::FORMAT_DATE);
    }

    /** @return string|null date au format AAAA-MM-JJ HH:MM, ou AAAA-MM-JJ (vide : effacer) */
    public static function dateHeure(?string $valeur, string $champ): ?string
    {
        if (null === $valeur || '' === trim($valeur)) {
            return null === $valeur ? null : '';
        }
        $date = self::analyser(trim($valeur), [self::FORMAT_DATE_HEURE, self::FORMAT_DATE], $champ, 'AAAA-MM-JJ ou AAAA-MM-JJ HH:MM, par exemple 2026-12-30 14:30');

        return $date->format(self::FORMAT_DATE_HEURE);
    }

    /** @param array<string, mixed> $donnees */
    public static function aucunChamp(array $donnees, string $consigne): void
    {
        if ([] === $donnees) {
            throw new ErreurMcp($consigne);
        }
    }

    /**
     * Liste de textes sans doublons ni vides.
     *
     * @param array<mixed>|null $valeur
     *
     * @return list<string>|null
     */
    public static function liste(?array $valeur, string $champ, int $maxElements, int $maxLongueur): ?array
    {
        if (null === $valeur) {
            return null;
        }
        if (count($valeur) > $maxElements) {
            throw new ErreurMcp(sprintf('« %s » a trop d\'éléments : %d au plus.', $champ, $maxElements));
        }
        $propres = [];
        foreach ($valeur as $element) {
            $texte = self::texte(is_scalar($element) ? (string) $element : null, $champ, $maxLongueur);
            if (null !== $texte && '' !== $texte) {
                $propres[mb_strtolower($texte)] ??= $texte;
            }
        }

        return array_values($propres);
    }

    /** @param list<string> $formats */
    private static function analyser(string $texte, array $formats, string $champ, string $attendu): \DateTimeImmutable
    {
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $texte);
            if (false !== $date && $date->format($format) === $texte) {
                return $date;
            }
        }

        throw new ErreurMcp(sprintf('« %s » : date invalide « %s » ; format attendu : %s.', $champ, $texte, $attendu));
    }
}
