<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Offre\Empreinte;

/** Intitulés des rubriques du CV et de la lettre, selon la langue de l'annonce (français par défaut, anglais si l'annonce l'est). */
final class LibellesCv
{
    /** Code ISO 639-1 ou nom de la langue (« en », « en-US », « anglais », « English »). */
    private const NOMS_ANGLAIS = ['en', 'english', 'anglais'];

    private const FRANCAIS = [
        'competences' => 'Compétences', 'experiences' => 'Expériences', 'formations' => 'Formation',
        'langues' => 'Langues', 'objet' => 'Candidature',
    ];
    private const ANGLAIS = [
        'competences' => 'Skills', 'experiences' => 'Experience', 'formations' => 'Education',
        'langues' => 'Languages', 'objet' => 'Application',
    ];

    /** @return array<string, string> */
    public static function pour(?string $langue): array
    {
        $mots = explode(' ', Empreinte::normaliser((string) $langue));

        return in_array($mots[0], self::NOMS_ANGLAIS, true) ? self::ANGLAIS : self::FRANCAIS;
    }
}
