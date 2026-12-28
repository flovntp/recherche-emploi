<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

/** Valide et borne la réponse de l'IA : on ne fait jamais confiance à ses valeurs, seulement à leur forme une fois bornées. */
final class LecteurAnalyses
{
    public const LIBELLE_MAX = 120;
    public const DETAIL_MAX = 300;
    public const COMPETENCES_MAX = 20;
    public const POINTS_MAX = 10;
    public const RESUME_MAX = 500;

    private const ETATS = [AnalyseConcordance::ETAT_COUVERTE, AnalyseConcordance::ETAT_PROCHE, AnalyseConcordance::ETAT_ABSENTE];

    /**
     * @param array<mixed> $reponse   la réponse validée par le schéma
     * @param list<int>    $idsAttendus identifiants des offres du lot ; les autres sont ignorés
     *
     * @return array<int, array{score: int, correspondances: list<array{libelle: string, preuve: string}>, manques: list<array{libelle: string, raison: string}>, competences: list<array{libelle: string, etat: string, couvertePar: ?string}>, resume: ?string}>
     */
    public function lire(array $reponse, array $idsAttendus): array
    {
        $lues = [];
        foreach (is_array($reponse['offres'] ?? null) ? $reponse['offres'] : [] as $element) {
            $id = is_array($element) && is_int($element['id'] ?? null) ? $element['id'] : null;
            if (null === $id || !in_array($id, $idsAttendus, true) || isset($lues[$id])) {
                continue;
            }
            $lues[$id] = [
                'score' => $this->score($element['score'] ?? 0),
                'correspondances' => $this->points($element['correspondances'] ?? null, 'preuve'),
                'manques' => $this->points($element['manques'] ?? null, 'raison'),
                'competences' => $this->competences($element['competences'] ?? null),
                'resume' => $this->texte($element['resume'] ?? null, self::RESUME_MAX),
            ];
        }

        return $lues;
    }

    private function score(mixed $valeur): int
    {
        return max(0, min(100, is_numeric($valeur) ? (int) round((float) $valeur) : 0));
    }

    /**
     * @return list<array<string, string>>
     */
    private function points(mixed $liste, string $cleDetail): array
    {
        $points = [];
        foreach (is_array($liste) ? $liste : [] as $element) {
            $libelle = is_array($element) ? $this->texte($element['libelle'] ?? null, self::LIBELLE_MAX) : null;
            if (null !== $libelle && count($points) < self::POINTS_MAX) {
                $points[] = ['libelle' => $libelle, $cleDetail => $this->texte($element[$cleDetail] ?? null, self::DETAIL_MAX) ?? ''];
            }
        }

        return $points;
    }

    /** @return list<array{libelle: string, etat: string, couvertePar: ?string}> */
    private function competences(mixed $liste): array
    {
        $competences = [];
        foreach (is_array($liste) ? $liste : [] as $element) {
            $libelle = is_array($element) ? $this->texte($element['libelle'] ?? null, self::LIBELLE_MAX) : null;
            if (null === $libelle || count($competences) >= self::COMPETENCES_MAX) {
                continue;
            }
            $etat = in_array($element['etat'] ?? null, self::ETATS, true) ? $element['etat'] : AnalyseConcordance::ETAT_ABSENTE;
            $couvertePar = AnalyseConcordance::ETAT_ABSENTE === $etat ? null : $this->texte($element['couverte_par'] ?? null, self::LIBELLE_MAX);
            $competences[] = ['libelle' => $libelle, 'etat' => $etat, 'couvertePar' => $couvertePar];
        }

        return $competences;
    }

    private function texte(mixed $valeur, int $maximum): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';

        return '' === $texte ? null : mb_substr($texte, 0, $maximum);
    }
}
