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
        return [
            'type' => 'object',
            'required' => ['titre', 'accroche', 'competences', 'experiences', 'formations', 'langues'],
            'properties' => self::proprietesContenu(),
        ];
    }

    /** Contenu du CV adapté, plus la lettre et la langue de l'annonce. @return array<string, mixed> */
    public static function variante(): array
    {
        return [
            'type' => 'object',
            'required' => ['titre', 'accroche', 'competences', 'experiences', 'formations', 'langues', 'lettre', 'langue'],
            'properties' => self::proprietesContenu() + ['lettre' => self::TEXTE, 'langue' => self::TEXTE],
        ];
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
