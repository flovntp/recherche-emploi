<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/** Schémas JSON attendus des réponses de l'IA pour les CV et les lettres. */
final class SchemasCv
{
    private const TEXTE = ['type' => 'string'];
    private const LISTE_TEXTES = ['type' => 'array', 'items' => ['type' => 'string']];

    /** @return array<string, mixed> */
    public static function contenu(): array
    {
        return self::objet(self::proprietesContenu());
    }

    /** Contenu du CV adapté, plus la lettre et la langue de l'annonce. @return array<string, mixed> */
    public static function variante(): array
    {
        return self::objet(self::proprietesContenu() + self::proprieteLettre() + self::proprieteLangue());
    }

    /** Le CV adapté refait seul : son contenu et sa langue. @return array<string, mixed> */
    public static function cvAdapte(): array
    {
        return self::objet(self::proprietesContenu() + self::proprieteLangue());
    }

    /** La lettre refaite seule. @return array<string, mixed> */
    public static function lettre(): array
    {
        return self::objet(self::proprieteLettre());
    }

    /**
     * Un objet dont toutes les propriétés sont requises.
     *
     * @param array<string, mixed> $proprietes
     *
     * @return array<string, mixed>
     */
    private static function objet(array $proprietes): array
    {
        return ['type' => 'object', 'required' => array_keys($proprietes), 'properties' => $proprietes];
    }

    /** @return array<string, mixed> */
    private static function proprieteLettre(): array
    {
        return ['lettre' => self::TEXTE];
    }

    /** @return array<string, mixed> */
    private static function proprieteLangue(): array
    {
        return ['langue' => self::TEXTE];
    }

    /** @return array<string, mixed> */
    private static function proprietesContenu(): array
    {
        return [
            'titre' => self::TEXTE,
            'accroche' => self::TEXTE,
            'competences' => self::LISTE_TEXTES,
            'experiences' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'required' => ['poste', 'entreprise', 'periode', 'points'],
                'properties' => array_fill_keys(ContenuCv::CLES_EXPERIENCE, self::TEXTE) + ['points' => self::LISTE_TEXTES],
            ]],
            'formations' => ['type' => 'array', 'items' => self::enregistrement(ContenuCv::CLES_FORMATION)],
            'langues' => ['type' => 'array', 'items' => self::enregistrement(ContenuCv::CLES_LANGUE)],
        ];
    }

    /**
     * @param list<string> $cles
     *
     * @return array<string, mixed>
     */
    private static function enregistrement(array $cles): array
    {
        return ['type' => 'object', 'properties' => array_fill_keys($cles, self::TEXTE)];
    }
}
