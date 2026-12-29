<?php

declare(strict_types=1);

namespace App\Ia;

/** Mise en forme des données jointes à une consigne. */
final class DonneesPrompt
{
    /**
     * JSON_HEX_TAG : un texte joint (annonce, profil) ne peut ouvrir ni fermer aucune balise de la consigne.
     *
     * @param array<string, mixed> $donnees
     */
    public static function json(array $donnees): string
    {
        return (string) json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG);
    }
}
