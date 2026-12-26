<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Profil\Experience;
use App\Profil\Normalisation;

/** Champs d'une expérience du profil : validation, lecture affichable et écriture sur l'entité. */
final class ChampsExperience
{
    /** Texte => [libellé, longueur maximale]. */
    private const TEXTES = [
        'poste' => ['Poste', 200],
        'entreprise' => ['Entreprise', 200],
        'debut' => ['Début', 50],
        'fin' => ['Fin', 50],
        'perimetre' => ['Périmètre', 4000],
    ];
    private const LISTES = ['resultats' => 'Résultats', 'technologies' => 'Technologies'];
    private const MAX_ELEMENTS = 30;
    private const MAX_LONGUEUR_ELEMENT = 500;

    /**
     * @param array<mixed> $brut l'objet « experience » reçu
     *
     * @return array<string, string|list<string>> champs fournis et valides
     */
    public static function normaliser(array $brut): array
    {
        $champs = [];
        foreach (self::TEXTES as $champ => [, $max]) {
            $valeur = ChampsValides::texte(isset($brut[$champ]) && is_scalar($brut[$champ]) ? (string) $brut[$champ] : null, $champ, $max);
            if (null !== $valeur) {
                $champs[$champ] = $valeur;
            }
        }
        foreach (array_keys(self::LISTES) as $champ) {
            $liste = ChampsValides::liste(isset($brut[$champ]) && is_array($brut[$champ]) ? $brut[$champ] : null, $champ, self::MAX_ELEMENTS, self::MAX_LONGUEUR_ELEMENT);
            if (null !== $liste) {
                $champs[$champ] = $liste;
            }
        }

        return $champs;
    }

    /** @param array<string, string|list<string>> $champs */
    public static function appliquer(Experience $experience, array $champs): void
    {
        foreach ($champs as $champ => $valeur) {
            match ($champ) {
                'poste' => $experience->setPoste((string) $valeur),
                'entreprise' => $experience->setEntreprise((string) $valeur),
                'debut' => $experience->setDebut((string) $valeur),
                'fin' => $experience->setFin((string) $valeur),
                'perimetre' => $experience->setPerimetre((string) $valeur),
                'resultats' => $experience->setResultats(Normalisation::liste($valeur)),
                'technologies' => $experience->setTechnologies(Normalisation::liste($valeur)),
                default => null,
            };
        }
    }

    /** @return array<string, string> valeur affichable de chaque champ (listes en une ligne) */
    public static function valeurs(Experience $experience): array
    {
        return [
            'poste' => (string) $experience->getPoste(),
            'entreprise' => (string) $experience->getEntreprise(),
            'debut' => (string) $experience->getDebut(),
            'fin' => (string) $experience->getFin(),
            'perimetre' => (string) $experience->getPerimetre(),
            'resultats' => implode(' ; ', $experience->getResultats()),
            'technologies' => implode(', ', $experience->getTechnologies()),
        ];
    }

    /**
     * Ne garde que ce qui change par rapport à l'expérience actuelle.
     *
     * @param array<string, string|list<string>> $champs
     *
     * @return array<string, string|list<string>>
     */
    public static function differences(Experience $experience, array $champs): array
    {
        $valeurs = self::valeurs($experience);

        return array_filter($champs, static fn (string|array $v, string $champ): bool => self::afficher($champ, $v) !== $valeurs[$champ], \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<string, string|list<string>> $champs
     * @param array<string, string>              $avant  vide pour un ajout
     *
     * @return list<array{champ: string, avant: ?string, apres: ?string}>
     */
    public static function changements(array $champs, array $avant): array
    {
        $changements = [];
        foreach ($champs as $champ => $valeur) {
            $changements[] = ['champ' => self::libelle($champ), 'avant' => $avant[$champ] ?? null, 'apres' => self::afficher($champ, $valeur)];
        }

        return $changements;
    }

    /** @param string|list<string> $valeur */
    private static function afficher(string $champ, string|array $valeur): string
    {
        return is_array($valeur) ? implode('resultats' === $champ ? ' ; ' : ', ', Normalisation::liste($valeur)) : $valeur;
    }

    private static function libelle(string $champ): string
    {
        return self::TEXTES[$champ][0] ?? self::LISTES[$champ] ?? $champ;
    }
}
