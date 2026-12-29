<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;
use App\Mcp\ErreurMcp;

/**
 * Les champs d'une candidature tels que les outils MCP les nomment : validation, passage vers DonneesCandidature
 * (le même objet que le formulaire du suivi) et valeurs affichables avant/après.
 */
final class ChampsCandidature
{
    /** Champ de l'outil => [propriété de DonneesCandidature, libellé affiché]. */
    private const CHAMPS = [
        'entreprise' => ['entreprise', 'Entreprise'],
        'poste' => ['intitule', 'Poste'],
        'lien_offre' => ['lien', 'Lien de l\'offre'],
        'source' => ['source', 'Source'],
        'statut' => ['statut', 'Statut'],
        'date_envoi' => ['dateEnvoi', 'Date d\'envoi'],
        'relance_prevue' => ['relancePrevue', 'Relance prévue'],
        'date_entretien' => ['dateEntretien', 'Date d\'entretien'],
        'contact' => ['contact', 'Contact'],
        'localisation' => ['localisation', 'Localisation'],
        'remuneration_mensuelle' => ['remunerationMensuelle', 'Rémunération mensuelle'],
        'notes' => ['notes', 'Notes'],
        'contrat' => ['contrat', 'Contrat'],
        'salaire' => ['salaire', 'Salaire'],
        'annonce' => ['annonce', 'Annonce'],
    ];
    private const LONGUEURS = [
        'entreprise' => 200, 'poste' => 300, 'lien_offre' => 500, 'source' => 100, 'contact' => 200, 'localisation' => 200, 'notes' => 10000,
        'contrat' => DonneesCandidature::CONTRAT_MAX, 'salaire' => DonneesCandidature::SALAIRE_MAX, 'annonce' => DonneesCandidature::ANNONCE_MAX,
    ];
    /** Champs de l'annonce collée : un texte vide garde l'ancien, il n'est donc pas proposé. */
    public const DE_L_ANNONCE = ['contrat', 'salaire', 'annonce'];
    private const REMUNERATION_MAX = 1_000_000;
    /** Repris de l'annonce : non modifiables quand une offre est liée à la candidature. */
    private const VERROUILLES = ['entreprise', 'poste', 'lien_offre', 'source', 'localisation', 'contrat', 'salaire', 'annonce'];

    /**
     * @param array<string, mixed> $bruts valeurs reçues par l'outil, null pour un champ non fourni
     *
     * @return array<string, string|int> champs fournis, validés et normalisés
     *
     * @throws ErreurMcp
     */
    public static function normaliser(array $bruts): array
    {
        $champs = [];
        foreach (self::LONGUEURS as $champ => $max) {
            $texte = ChampsValides::texte($bruts[$champ] ?? null, $champ, $max);
            $champs[$champ] = '' === $texte && in_array($champ, self::DE_L_ANNONCE, true) ? null : $texte;
        }
        $champs['statut'] = null === ($bruts['statut'] ?? null) ? null : self::statut((string) $bruts['statut'])->value;
        $champs['date_envoi'] = ChampsValides::date($bruts['date_envoi'] ?? null, 'date_envoi');
        $champs['relance_prevue'] = ChampsValides::date($bruts['relance_prevue'] ?? null, 'relance_prevue');
        $champs['date_entretien'] = ChampsValides::dateHeure($bruts['date_entretien'] ?? null, 'date_entretien');
        $champs['remuneration_mensuelle'] = ChampsValides::entier($bruts['remuneration_mensuelle'] ?? null, 'remuneration_mensuelle', 0, self::REMUNERATION_MAX);

        return array_filter($champs, static fn (mixed $v): bool => null !== $v);
    }

    /** @throws ErreurMcp */
    public static function statut(string $libelle): StatutCandidature
    {
        $statut = StatutCandidature::tryFrom(trim($libelle));
        if (null === $statut) {
            throw new ErreurMcp(sprintf('Statut inconnu « %s ». Valeurs possibles : %s.', $libelle, implode(', ', StatutCandidature::libelles())));
        }

        return $statut;
    }

    /**
     * @param array<string, mixed> $champs champs d'une modification
     *
     * @throws ErreurMcp un champ repris de l'offre liée est demandé
     */
    public static function refuserVerrouilles(Candidature $candidature, array $champs): void
    {
        $refuses = array_intersect(self::VERROUILLES, array_keys($champs));
        if ($candidature->champsVerrouilles() && [] !== $refuses) {
            throw new ErreurMcp(sprintf(
                'La candidature n°%d est liée à une offre de la veille : %s viennent de l\'annonce et ne se modifient pas. Retirez : %s.',
                (int) $candidature->getId(),
                implode(', ', self::VERROUILLES),
                implode(', ', $refuses),
            ));
        }
    }

    /** @param array<string, string|int> $champs */
    public static function appliquer(DonneesCandidature $donnees, array $champs): void
    {
        foreach ($champs as $champ => $valeur) {
            $propriete = self::CHAMPS[$champ][0] ?? null;
            if (null === $propriete) {
                continue;
            }
            $donnees->$propriete = match ($champ) {
                'statut' => StatutCandidature::from((string) $valeur),
                'date_envoi', 'relance_prevue', 'date_entretien' => '' === $valeur ? null : new \DateTimeImmutable((string) $valeur),
                'remuneration_mensuelle' => (int) $valeur,
                // Pour entreprise et poste, un texte vide reste vide : la validation le refuse.
                default => '' === $valeur && !in_array($champ, ['entreprise', 'poste'], true) ? null : (string) $valeur,
            };
        }
    }

    /** @return array<string, string> valeurs affichables par champ d'outil (vide : non renseigné) */
    public static function valeurs(DonneesCandidature $donnees): array
    {
        $valeurs = [];
        foreach (self::CHAMPS as $champ => [$propriete]) {
            $valeur = $donnees->$propriete;
            $valeurs[$champ] = match (true) {
                $valeur instanceof StatutCandidature => $valeur->value,
                $valeur instanceof \DateTimeImmutable => $valeur->format('date_entretien' === $champ ? ChampsValides::FORMAT_DATE_HEURE : ChampsValides::FORMAT_DATE),
                default => null === $valeur ? '' : (string) $valeur,
            };
        }

        return $valeurs;
    }

    /**
     * Ne garde que ce qui change vraiment par rapport à l'état actuel.
     *
     * @param array<string, string|int> $champs
     *
     * @return array<string, string|int>
     */
    public static function differences(DonneesCandidature $actuelles, array $champs): array
    {
        $valeurs = self::valeurs($actuelles);

        return array_filter($champs, static fn (string|int $v, string $champ): bool => (string) $v !== ($valeurs[$champ] ?? ''), \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<string, string|int> $champs
     * @param array<string, string>     $avant  valeurs actuelles ; vide pour une création
     *
     * @return list<array{champ: string, avant: ?string, apres: ?string}>
     */
    public static function changements(array $champs, array $avant): array
    {
        $changements = [];
        foreach ($champs as $champ => $valeur) {
            $changements[] = [
                'champ' => self::CHAMPS[$champ][1] ?? $champ,
                'avant' => isset($avant[$champ]) ? self::affichage($champ, $avant[$champ]) : null,
                'apres' => self::affichage($champ, (string) $valeur),
            ];
        }

        return $changements;
    }

    /** Le texte d'une annonce est trop long pour la carte à confirmer : seule sa longueur s'affiche. */
    private static function affichage(string $champ, string $valeur): string
    {
        return 'annonce' !== $champ || '' === $valeur ? $valeur : sprintf('texte de l\'annonce (%d caractères)', mb_strlen($valeur));
    }
}
