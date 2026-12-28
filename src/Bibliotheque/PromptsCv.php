<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Ia\ConsigneSecurite;

/** Consignes envoyées à l'IA pour les CV et les lettres (le schéma attendu est ajouté par le fournisseur). */
final class PromptsCv
{
    private const REGLE = 'N\'invente jamais une expérience, une technologie, un diplôme ou un chiffre absents du profil. ';
    private const FORMAT_CONTENU = 'Réponds par : titre (intitulé du poste visé), accroche (2 à 3 phrases), competences (liste, les plus pertinentes d\'abord), '
        .'experiences (poste, entreprise, periode « AAAA-MM – AAAA-MM » ou « AAAA-MM – présent », points : réalisations reformulées, concrètes et chiffrées quand le profil le permet), '
        .'formations (intitule, etablissement, annee), langues (langue, niveau). ';

    /** @param array<string, mixed> $profil */
    public static function base(string $metier, array $profil): string
    {
        return "Tu rédiges le CV de base d'un candidat pour le métier « $metier ». Mets en avant les compétences et les expériences "
            .'les plus utiles à ce métier, écarte ou raccourcis le reste, reformule en phrases courtes. '
            .'Écris dans la langue du profil. '.self::REGLE.self::FORMAT_CONTENU
            ."\n\nProfil du candidat :\n".self::json($profil);
    }

    /**
     * @param array<string, mixed> $base  contenu du CV de base
     * @param array<string, mixed> $offre
     * @param array<string, mixed> $profil
     */
    public static function variante(string $metier, array $base, array $offre, array $profil): string
    {
        return "Tu adaptes le CV de base d'un candidat (métier « $metier ») à une offre précise, puis tu rédiges sa lettre de motivation. "
            .'Détecte la langue de l\'annonce : le CV adapté ET la lettre sont écrits dans cette langue (traduis le contenu du CV si besoin) ; '
            .'« langue » en donne le code ISO 639-1 en minuscules (ex. « fr », « en »). Reprends en priorité les mots-clés et exigences de l\'annonce que le profil couvre réellement. '
            .self::REGLE.ConsigneSecurite::DONNEES_EXTERNES.self::FORMAT_CONTENU
            .'« lettre » : 3 à 4 paragraphes en texte brut séparés par une ligne vide, avec formule d\'appel et de politesse, sans nom de destinataire inventé, '
            ."sans coordonnées (elles sont ajoutées à part).\n\nOffre :\n".self::json($offre)
            ."\n\nCV de base :\n".self::json($base)."\n\nProfil complet du candidat :\n".self::json($profil);
    }

    /** @param array<string, mixed> $donnees */
    private static function json(array $donnees): string
    {
        return (string) json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
