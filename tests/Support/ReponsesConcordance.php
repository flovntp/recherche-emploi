<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Offre\Offre;

/** Réponses fictives de l'IA pour l'analyse de concordance (forme exigée par PromptsConcordance::schema). */
final class ReponsesConcordance
{
    /**
     * @param list<array<string, mixed>> $competences
     *
     * @return array<string, mixed>
     */
    public static function entree(int $id, mixed $score, array $competences = []): array
    {
        return [
            'id' => $id,
            'score' => $score,
            'correspondances' => [['libelle' => 'PHP depuis 8 ans', 'preuve' => 'Développeur chez Acme, 2018-2026']],
            'manques' => [['libelle' => 'Kubernetes', 'raison' => 'Aucune expérience citée']],
            'competences' => $competences,
            'resume' => 'Vous développeriez des API en PHP.',
        ];
    }

    /**
     * Une réponse qui note toutes ces offres du même score.
     *
     * @param list<Offre> $offres
     *
     * @return array<string, mixed>
     */
    public static function pour(array $offres, int $score = 70): array
    {
        return ['offres' => array_map(static fn (Offre $o): array => self::entree((int) $o->getId(), $score), $offres)];
    }
}
