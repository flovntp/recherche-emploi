<?php

declare(strict_types=1);

namespace App\Donnees;

/**
 * Rend un texte venu d'une source enregistrable en base : PostgreSQL refuse les octets nuls, l'UTF-8 invalide et les
 * textes plus longs que leur colonne (SQLite, lui, accepte tout).
 */
final class TexteBorne
{
    /** Longueur d'adresse au-delà de laquelle elle n'est pas gardée : coupée, elle ne marcherait pas. */
    public const URL_MAX = 2000;

    /** Au-delà de $maximum caractères, le texte est coupé et finit par « … ». */
    public static function raccourcir(?string $texte, int $maximum): ?string
    {
        if (null === $texte) {
            return null;
        }
        $texte = self::nettoyer($texte);

        return mb_strlen($texte) <= $maximum ? $texte : rtrim(mb_substr($texte, 0, $maximum - 1)).'…';
    }

    /**
     * Un identifiant trop long est remplacé par son condensat, jamais coupé : deux identifiants longs ne doivent pas se
     * confondre, et le même doit toujours redonner la même valeur.
     */
    public static function identifiant(string $id, int $maximum = 200): string
    {
        $id = self::nettoyer($id);

        return mb_strlen($id) <= $maximum ? $id : 'sha256:'.hash('sha256', $id);
    }

    /** L'adresse nettoyée, ou null si elle est absente ou trop longue (voir URL_MAX). */
    public static function adresse(?string $url): ?string
    {
        $url = null === $url ? null : self::nettoyer($url);

        return null === $url || mb_strlen($url) > self::URL_MAX ? null : $url;
    }

    private static function nettoyer(string $texte): string
    {
        return mb_scrub(str_replace("\0", '', $texte), 'UTF-8');
    }
}
