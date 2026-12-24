<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Offre\Empreinte;

/** Noms de fichiers et dossiers des CV et lettres : ASCII, sans espace ni caractère spécial. */
final class NomsFichiers
{
    public const PREFIXE_CV = 'CV';
    public const PREFIXE_LETTRE = 'LM';
    public const METIER_PAR_DEFAUT = 'Metier';
    public const NOM_PAR_DEFAUT = 'Candidat';
    public const SLUG_MAX = 100;

    /** « Architecte IA » → « ArchitecteIa » ; « Éloïse de la Tour » → « EloiseDeLaTour ». */
    public static function mot(string $texte, string $parDefaut): string
    {
        $mots = array_map(ucfirst(...), self::mots($texte));

        return [] === $mots ? $parDefaut : implode('', $mots);
    }

    /** Dossier du métier : « Architecte IA » → « architecte-ia ». */
    public static function slug(string $libelle): string
    {
        $slug = substr(implode('-', self::mots($libelle)), 0, self::SLUG_MAX);

        return '' === $slug ? 'metier' : rtrim($slug, '-');
    }

    public static function cv(string $metier, ?string $nom): string
    {
        return self::nommer(self::PREFIXE_CV, $metier, $nom);
    }

    public static function lettre(string $metier, ?string $nom): string
    {
        return self::nommer(self::PREFIXE_LETTRE, $metier, $nom);
    }

    /** @return list<string> */
    private static function mots(string $texte): array
    {
        return array_values(array_filter(explode(' ', self::cle($texte)), static fn (string $m): bool => '' !== $m));
    }

    /** Libellé normalisé (casse, accents, ponctuation ignorés) ; « + » et « # » deviennent « plus » et « sharp ». */
    public static function cle(string $texte): string
    {
        return Empreinte::normaliser(strtr($texte, ['+' => 'plus', '#' => 'sharp']));
    }

    private static function nommer(string $prefixe, string $metier, ?string $nom): string
    {
        return sprintf('%s_%s_%s.pdf', $prefixe, self::mot($metier, self::METIER_PAR_DEFAUT), self::mot((string) $nom, self::NOM_PAR_DEFAUT));
    }
}
