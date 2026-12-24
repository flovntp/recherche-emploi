<?php

declare(strict_types=1);

namespace App\Profil;

/** Nettoyage des valeurs venant de l'IA ou d'un formulaire. */
final class Normalisation
{
    public const PAR_LIGNE = '/\r\n|\r|\n/';
    public const PAR_VIRGULE = '/[\r\n,;]+/u';

    public static function chaine(mixed $valeur): ?string
    {
        if (is_int($valeur) || is_float($valeur)) {
            $valeur = (string) $valeur;
        }
        $valeur = is_string($valeur) ? trim($valeur) : '';

        return '' === $valeur ? null : $valeur;
    }

    /**
     * Liste de textes sans doublons ni vides. Accepte un texte (coupé selon $separateur) ou un tableau.
     *
     * @return list<string>
     */
    public static function liste(mixed $valeur, string $separateur = self::PAR_LIGNE): array
    {
        if (is_string($valeur)) {
            $valeur = preg_split($separateur, $valeur) ?: [];
        }
        $propres = [];
        foreach (is_array($valeur) ? $valeur : [] as $element) {
            $texte = self::chaine($element);
            if (null !== $texte) {
                $propres[mb_strtolower($texte)] ??= $texte;
            }
        }

        return array_values($propres);
    }

    /**
     * Ajoute à une liste les éléments nouveaux (comparaison sans casse).
     *
     * @param list<string> $existants
     *
     * @return list<string>
     */
    public static function fusionner(array $existants, mixed $nouveaux): array
    {
        return self::liste([...$existants, ...self::liste($nouveaux)]);
    }

    /**
     * Liste d'enregistrements à clés fixes ; les lignes sans aucune valeur sont écartées.
     *
     * @param list<string> $cles
     *
     * @return list<array<string, string>>
     */
    public static function enregistrements(mixed $valeur, array $cles): array
    {
        $propres = [];
        foreach (is_array($valeur) ? $valeur : [] as $ligne) {
            $ligne = is_array($ligne) ? $ligne : [];
            $propre = [];
            foreach ($cles as $cle) {
                $propre[$cle] = self::chaine($ligne[$cle] ?? null) ?? '';
            }
            if ('' !== implode('', $propre)) {
                $propres[] = $propre;
            }
        }

        return $propres;
    }
}
