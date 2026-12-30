<?php

declare(strict_types=1);

namespace App\Offre;

/**
 * Deux annonces qui désignent sans doute le même poste, sans être identiques (voir Empreinte). Sert à signaler, jamais à
 * fusionner : même entreprise et intitulés proches.
 */
final class Ressemblance
{
    private const FORMES_JURIDIQUES = ['sas', 'sasu', 'sarl', 'sa', 'eurl'];
    private const COMPOSES = ['full stack' => 'fullstack', 'back end' => 'backend', 'front end' => 'frontend'];
    private const MOTS_VIDES = [
        'et', 'de', 'du', 'des', 'd', 'la', 'le', 'les', 'l', 'en', 'a', 'au', 'pour', 'and', 'of', 'the',
        'e', 'se', 'euse', 'ne', 're', 'trice', 'h', 'f', 'x', 'm', 'w',
    ];
    private const METIER = 'developpeur';
    private const SYNONYMES_METIER = ['developpeur', 'developpeuse', 'developer', 'dev', 'ingenieur', 'ingenieure', 'engineer'];
    /** Part minimale des mots du plus long intitulé qui doivent se retrouver dans le plus court. */
    private const PART_COMMUNE_MIN = 0.8;

    /** Nom d'entreprise normalisé, sans forme juridique ni précision entre parenthèses (« (pour un client) ») ; chaîne vide si inconnue. */
    public static function entreprise(?string $nom): string
    {
        $complet = Empreinte::normaliser((string) $nom);
        $sansPrecision = Empreinte::normaliser(preg_replace('/\([^()]*\)/u', ' ', (string) $nom) ?? '');
        $mots = self::decouper('' === $sansPrecision ? $complet : $sansPrecision);
        $sansForme = array_diff($mots, self::FORMES_JURIDIQUES);

        return implode(' ', [] === $sansForme ? $mots : $sansForme);
    }

    /** @return list<string> les mots qui comptent dans un intitulé, sans doublon */
    public static function mots(string $intitule): array
    {
        $mots = self::decouper(strtr(Empreinte::intitule($intitule), self::COMPOSES));

        return array_values(array_unique(array_map(
            static fn (string $mot): string => in_array($mot, self::SYNONYMES_METIER, true) ? self::METIER : $mot,
            array_diff($mots, self::MOTS_VIDES),
        )));
    }

    public static function intitulesProches(string $a, string $b): bool
    {
        return self::motsProches(self::mots($a), self::mots($b));
    }

    /**
     * Le plus court est entièrement contenu dans l'autre, qui n'a que peu de mots en plus : un mot remplacé par un autre
     * (junior / senior) ne passe jamais.
     *
     * @param list<string> $a résultat de mots()
     * @param list<string> $b résultat de mots()
     */
    public static function motsProches(array $a, array $b): bool
    {
        $communs = count(array_intersect($a, $b));

        return $communs > 0
            && $communs === min(count($a), count($b))
            && $communs / max(count($a), count($b)) >= self::PART_COMMUNE_MIN;
    }

    /** @return list<string> */
    private static function decouper(string $texte): array
    {
        return preg_split('/ /', $texte, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
