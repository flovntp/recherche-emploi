<?php

declare(strict_types=1);

namespace App\Profil;

/** Schémas JSON attendus des réponses de l'IA pour le profil. */
final class SchemasProfil
{
    /** Champs qu'une question peut viser. */
    public const CHAMPS_QUESTION = ['dates', 'perimetre', 'resultats', 'technologies', 'resume', 'titre', 'competences', 'langues', 'formations'];

    private const TEXTE = ['type' => ['string', 'null']];
    private const LISTE_TEXTES = ['type' => 'array', 'items' => ['type' => 'string']];

    /** @return array<string, mixed> */
    public static function profil(): array
    {
        return [
            'type' => 'object',
            'required' => ['experiences'],
            'properties' => [
                'identite' => ['type' => 'object', 'properties' => array_fill_keys(['nom', 'titre', 'email', 'telephone', 'ville'], self::TEXTE)],
                'resume' => self::TEXTE,
                'experiences' => ['type' => 'array', 'items' => self::experience()],
                'competences' => self::LISTE_TEXTES,
                'formations' => ['type' => 'array', 'items' => self::enregistrement(['intitule', 'etablissement', 'annee'])],
                'langues' => ['type' => 'array', 'items' => self::enregistrement(['langue', 'niveau'])],
                'liens' => ['type' => 'array', 'items' => self::enregistrement(['libelle', 'url'])],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function questions(): array
    {
        return [
            'type' => 'object',
            'required' => ['questions'],
            'properties' => ['questions' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'required' => ['texte', 'champ'],
                'properties' => [
                    'texte' => ['type' => 'string'],
                    'champ' => ['type' => 'string', 'enum' => self::CHAMPS_QUESTION],
                    'experience' => ['type' => ['integer', 'null']],
                ],
            ]]],
        ];
    }

    /** @return array<string, mixed> */
    public static function corrections(): array
    {
        return [
            'type' => 'object',
            'required' => ['corrections'],
            'properties' => ['corrections' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'required' => ['champ', 'valeur'],
                'properties' => ['champ' => ['type' => 'string']],
            ]]],
        ];
    }

    /** @return array<string, mixed> */
    private static function experience(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'poste' => self::TEXTE,
                'entreprise' => self::TEXTE,
                'debut' => self::TEXTE,
                'fin' => self::TEXTE,
                'perimetre' => self::TEXTE,
                'resultats' => self::LISTE_TEXTES,
                'technologies' => self::LISTE_TEXTES,
            ],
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
