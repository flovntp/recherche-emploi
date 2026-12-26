<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Profil\Normalisation;
use App\Profil\Profil;

/** Champs du profil (hors expériences) tels que les outils MCP les nomment : lecture, écriture et listes à enregistrements. */
final class ChampsProfil
{
    /** Champ de l'identité => [libellé, longueur maximale]. */
    public const IDENTITE = [
        'nom_complet' => ['Nom', 200],
        'titre' => ['Titre', 200],
        'ville' => ['Ville', 200],
        'email' => ['E-mail', 200],
        'telephone' => ['Téléphone', 50],
    ];
    public const ACCROCHE_MAX = 4000;
    /** Liste à enregistrements => [clés, clé obligatoire]. */
    public const LANGUES = [['langue', 'niveau'], 'langue'];
    public const FORMATIONS = [['intitule', 'etablissement', 'annee'], 'intitule'];

    public static function valeurIdentite(Profil $profil, string $champ): string
    {
        return (string) match ($champ) {
            'nom_complet' => $profil->getNomComplet(),
            'titre' => $profil->getTitre(),
            'ville' => $profil->getVille(),
            'email' => $profil->getEmail(),
            'telephone' => $profil->getTelephone(),
            default => '',
        };
    }

    /** @param array<string, string> $champs */
    public static function appliquerIdentite(Profil $profil, array $champs): void
    {
        foreach ($champs as $champ => $valeur) {
            match ($champ) {
                'nom_complet' => $profil->setNomComplet($valeur),
                'titre' => $profil->setTitre($valeur),
                'ville' => $profil->setVille($valeur),
                'email' => $profil->setEmail($valeur),
                'telephone' => $profil->setTelephone($valeur),
                default => null,
            };
        }
    }

    /**
     * Compétences après retrait puis ajout (comparaison sans casse).
     *
     * @param list<string> $actuelles
     * @param list<string> $ajouter
     * @param list<string> $retirer
     *
     * @return list<string>
     */
    public static function competences(array $actuelles, array $ajouter, array $retirer): array
    {
        $aRetirer = array_map('mb_strtolower', $retirer);
        $gardees = array_values(array_filter($actuelles, static fn (string $c): bool => !in_array(mb_strtolower($c), $aRetirer, true)));

        return Normalisation::fusionner($gardees, $ajouter);
    }

    /**
     * @param list<array<string, string>> $lignes
     * @param list<string>                $cles
     */
    public static function afficherEnregistrements(array $lignes, array $cles): string
    {
        return implode(' ; ', array_map(static fn (array $l): string => implode(' / ', array_filter(array_map(static fn (string $c): string => $l[$c] ?? '', $cles))), $lignes));
    }
}
