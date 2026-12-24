<?php

declare(strict_types=1);

namespace App\Offre;

/** Empreinte d'une offre : entreprise + intitulé + ville, sans accents, casse ni ponctuation. Sert à fusionner les doublons. */
final class Empreinte
{
    private const MENTION_GENRE = '/\(?\b[hf]\s*[\/-]\s*[hf]\b\)?/iu';
    private const BRUIT_LIEU = '/\b(cedex|arrondissement)\b|[\d()]+/iu';
    private const CLE_REMOTE = 'remote';
    private const LIGATURES = ['œ' => 'oe', 'Œ' => 'oe', 'æ' => 'ae', 'Æ' => 'ae'];

    public static function calculer(?string $entreprise, string $intitule, ?string $lieu, bool $remote): string
    {
        $morceaux = [
            self::normaliser((string) $entreprise),
            self::normaliser(preg_replace(self::MENTION_GENRE, ' ', $intitule) ?? $intitule),
            $remote ? self::CLE_REMOTE : self::normaliser(preg_replace(self::BRUIT_LIEU, ' ', (string) $lieu) ?? ''),
        ];

        return sha1(implode('|', $morceaux));
    }

    /** Minuscules, sans accents, mots séparés par une espace. */
    public static function normaliser(string $texte): string
    {
        $texte = strtr($texte, self::LIGATURES);
        $decompose = \Normalizer::normalize($texte, \Normalizer::FORM_D);
        $sansAccent = preg_replace('/\p{Mn}+/u', '', false === $decompose ? $texte : $decompose) ?? $texte;

        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($sansAccent)) ?? '');
    }
}
