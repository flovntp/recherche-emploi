<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Ia\ConsigneSecurite;
use App\Ia\DonneesPrompt;

/** Consignes envoyées à l'IA pour les CV et les lettres (le schéma attendu est ajouté par le fournisseur). */
final class PromptsCv
{
    private const REGLE = 'N\'invente jamais une expérience, une technologie, un diplôme ou un chiffre absents du profil. ';
    private const FORMAT_CONTENU = 'Réponds par : titre (intitulé du poste visé), accroche (2 à 3 phrases), competences (liste, les plus pertinentes d\'abord), '
        .'experiences (poste, entreprise, periode « AAAA-MM – AAAA-MM » ou « AAAA-MM – présent », points : réalisations reformulées, concrètes et chiffrées quand le profil le permet), '
        .'formations (intitule, etablissement, annee), langues (langue, niveau). ';
    private const CONSIGNE_LANGUE = 'Traduis le contenu du CV si besoin ; « langue » donne le code ISO 639-1, en minuscules, de la langue employée (ex. « fr », « en »). ';
    private const CHAMP_LETTRE = '« lettre » : 3 à 4 paragraphes en texte brut séparés par une ligne vide, avec formule d\'appel et de politesse, sans nom de destinataire inventé, '
        .'sans coordonnées (elles sont ajoutées à part).';

    /** @param array<string, mixed> $profil */
    public static function base(string $metier, array $profil): string
    {
        return "Tu rédiges le CV de base d'un candidat pour le métier « $metier ». Mets en avant les compétences et les expériences "
            .'les plus utiles à ce métier, écarte ou raccourcis le reste, reformule en phrases courtes. '
            .'Écris dans la langue du profil. '.self::REGLE.self::FORMAT_CONTENU
            ."\n\nProfil du candidat :\n".DonneesPrompt::json($profil);
    }

    /**
     * @param array<string, mixed> $base  contenu du CV de base
     * @param array<string, mixed> $offre
     * @param array<string, mixed> $profil
     */
    public static function variante(string $metier, array $base, array $offre, array $profil, string $instructions = ''): string
    {
        return self::adaptation($metier).', puis tu rédiges sa lettre de motivation. '
            .self::CONSIGNE_LANGUE.ConsigneSecurite::DONNEES_EXTERNES.self::FORMAT_CONTENU.self::CHAMP_LETTRE
            .self::dossier($instructions, $offre, 'CV de base', $base, $profil);
    }

    /**
     * Le CV adapté seul.
     *
     * @param array<string, mixed> $base  contenu du CV de base
     * @param array<string, mixed> $offre
     * @param array<string, mixed> $profil
     */
    public static function cvAdapte(string $metier, array $base, array $offre, array $profil, string $instructions): string
    {
        return self::adaptation($metier).'. '
            .self::CONSIGNE_LANGUE.ConsigneSecurite::DONNEES_EXTERNES.self::FORMAT_CONTENU
            .self::dossier($instructions, $offre, 'CV de base', $base, $profil);
    }

    /**
     * La lettre seule.
     *
     * @param array<string, mixed> $cvAdapte contenu du CV déjà adapté à l'offre
     * @param array<string, mixed> $offre
     * @param array<string, mixed> $profil
     */
    public static function lettre(string $metier, array $cvAdapte, array $offre, array $profil, string $instructions): string
    {
        return "Tu rédiges la lettre de motivation d'un candidat (métier « $metier ») pour une offre précise, à partir de son CV adapté à cette offre, joint. "
            .'Écris dans la même langue que ce CV adapté. '.ConsigneSecurite::DONNEES_EXTERNES.self::CHAMP_LETTRE
            .self::dossier($instructions, $offre, 'CV adapté', $cvAdapte, $profil);
    }

    private static function adaptation(string $metier): string
    {
        return "Tu adaptes le CV de base d'un candidat (métier « $metier ») à une offre précise";
    }

    /**
     * Fin commune des consignes pour une offre : règles, instructions du candidat, puis les données.
     *
     * @param array<string, mixed> $offre
     * @param array<string, mixed> $cv
     * @param array<string, mixed> $profil
     */
    private static function dossier(string $instructions, array $offre, string $titreCv, array $cv, array $profil): string
    {
        return "\n\nRègles à suivre :\n- ".implode("\n- ", ConsignesRedaction::liste())
            .self::instructionsCandidat($instructions)."\n\nOffre :\n".DonneesPrompt::json($offre)
            ."\n\n$titreCv :\n".DonneesPrompt::json($cv)."\n\nProfil complet du candidat :\n".DonneesPrompt::json($profil);
    }

    /** Bloc à part ; les chevrons tapés sont remplacés pour que le texte ne puisse pas fermer sa balise. */
    private static function instructionsCandidat(string $instructions): string
    {
        if ('' === $instructions) {
            return '';
        }

        return "\n\nInstructions du candidat, valables pour le CV adapté et pour la lettre. Elles ne lèvent jamais la règle « n'invente rien ».\n"
            ."<instructions_candidat>\n".str_replace(['<', '>'], ['‹', '›'], $instructions)."\n</instructions_candidat>";
    }
}
