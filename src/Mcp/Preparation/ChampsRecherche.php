<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Recherche\Recherche;

/** Champs d'une recherche tels que les outils MCP les nomment : validation, écriture sur l'entité et valeurs affichables. */
final class ChampsRecherche
{
    public const MAX_INTITULES = 20;
    private const MAX_LONGUEUR = 200;
    private const RAYON_MIN = 1;
    private const RAYON_MAX = 500;
    private const LIBELLES = ['intitules' => 'Intitulés', 'remote' => 'Full remote', 'ville' => 'Ville', 'rayon_km' => 'Rayon (km)', 'active' => 'Active'];

    /**
     * @param array<string, mixed> $bruts null : champ non fourni
     *
     * @return array<string, string|int|bool|list<string>>
     */
    public static function normaliser(array $bruts): array
    {
        $champs = [
            'intitules' => ChampsValides::liste($bruts['intitules'] ?? null, 'intitules', self::MAX_INTITULES, self::MAX_LONGUEUR),
            'remote' => $bruts['remote'] ?? null,
            'ville' => ChampsValides::texte($bruts['ville'] ?? null, 'ville', self::MAX_LONGUEUR),
            'rayon_km' => ChampsValides::entier($bruts['rayon_km'] ?? null, 'rayon_km', self::RAYON_MIN, self::RAYON_MAX),
            'active' => $bruts['active'] ?? null,
        ];

        return array_filter($champs, static fn (mixed $v): bool => null !== $v);
    }

    /** @param array<string, string|int|bool|list<string>> $champs */
    public static function appliquer(Recherche $recherche, array $champs): void
    {
        foreach ($champs as $champ => $valeur) {
            match ($champ) {
                'intitules' => $recherche->setIntitules((array) $valeur),
                'remote' => $recherche->setRemote((bool) $valeur),
                'ville' => $recherche->setVille((string) $valeur),
                'rayon_km' => $recherche->setRayonKm((int) $valeur),
                'active' => $recherche->setActive((bool) $valeur),
                default => null,
            };
        }
    }

    /** @return array<string, string> */
    public static function valeurs(Recherche $recherche): array
    {
        return [
            'intitules' => implode(', ', $recherche->getIntitules()),
            'remote' => self::oui($recherche->isRemote()),
            'ville' => (string) $recherche->getVille(),
            'rayon_km' => (string) $recherche->getRayonKm(),
            'active' => self::oui($recherche->isActive()),
        ];
    }

    /**
     * @param array<string, string|int|bool|list<string>> $champs
     *
     * @return array<string, string|int|bool|list<string>> ce qui change par rapport à l'état actuel
     */
    public static function differences(Recherche $recherche, array $champs): array
    {
        $valeurs = self::valeurs($recherche);

        return array_filter($champs, static fn (mixed $v, string $champ): bool => self::afficher($champ, $v) !== $valeurs[$champ], \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<string, string|int|bool|list<string>> $champs
     * @param array<string, string>                       $avant  vide pour une création
     *
     * @return list<array{champ: string, avant: ?string, apres: ?string}>
     */
    public static function changements(array $champs, array $avant): array
    {
        $changements = [];
        foreach ($champs as $champ => $valeur) {
            $changements[] = ['champ' => self::LIBELLES[$champ] ?? $champ, 'avant' => $avant[$champ] ?? null, 'apres' => self::afficher($champ, $valeur)];
        }

        return $changements;
    }

    private static function afficher(string $champ, mixed $valeur): string
    {
        return match (true) {
            is_array($valeur) => implode(', ', $valeur),
            is_bool($valeur) => self::oui($valeur),
            default => (string) $valeur,
        };
    }

    private static function oui(bool $valeur): string
    {
        return $valeur ? 'oui' : 'non';
    }
}
