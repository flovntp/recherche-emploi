<?php

declare(strict_types=1);

namespace App\Profil;

use App\Ia\ConsigneSecurite;

/** Consignes envoyées à l'IA pour le profil (le schéma attendu est ajouté par le fournisseur). */
final class PromptsProfil
{
    private const REGLE = 'N\'invente jamais une information absente : laisse null ou une liste vide.';

    public static function extraction(string $texteCv): string
    {
        return "Tu extrais le profil professionnel structuré d'un CV. Dates au format AAAA-MM quand c'est possible, "
            ."« fin » vide pour un poste en cours. Une expérience par poste, du plus récent au plus ancien. "
            .ConsigneSecurite::DONNEES_EXTERNES.self::REGLE."\n\nTexte du CV :\n---\n".$texteCv."\n---";
    }

    /** @param array<string, mixed> $profil profil exporté (expériences numérotées à partir de 0) */
    public static function questions(array $profil, int $maximum): string
    {
        return sprintf(
            "Tu aides un candidat à compléter son profil avant de générer des CV. Repère ce qui est ambigu ou manquant : "
            .'dates incertaines, périmètre flou (équipe, budget, responsabilités), résultats non chiffrés, technologies non citées. '
            .'Pose au plus %d questions courtes, précises, en français, une seule information par question, classées de la plus utile à la moins utile. '
            ."« champ » vaut l'un de : %s. « experience » est le numéro (à partir de 0) de l'expérience concernée, ou null pour le profil général.\n\n"
            ."Profil actuel :\n%s",
            $maximum,
            implode(', ', SchemasProfil::CHAMPS_QUESTION),
            json_encode($profil, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );
    }

    /** @param array<string, mixed>|null $experience expérience visée, ou null pour le profil général */
    public static function correctif(string $question, string $champ, string $reponse, ?array $experience): string
    {
        $contexte = null === $experience ? 'le profil général' : "l'expérience suivante :\n".json_encode($experience, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return "Un candidat répond à une question sur son profil. Déduis de sa réponse les corrections à appliquer à $contexte\n\n"
            ."Question (champ « $champ ») : $question\nRéponse du candidat : $reponse\n\n"
            .'Chaque correction est {"champ", "valeur"}. Champs d\'expérience : poste, entreprise, debut, fin (AAAA-MM), perimetre (texte), '
            .'resultats (liste de phrases chiffrées), technologies (liste). Champs de profil : titre, resume, ville, competences (liste), '
            .'langues ([{langue, niveau}]), formations ([{intitule, etablissement, annee}]). Ne renvoie que ce que la réponse apporte. '
            .self::REGLE.' Si la réponse n\'apporte rien, renvoie une liste vide.';
    }
}
