<?php

declare(strict_types=1);

namespace App\Candidature;

/** Chiffres du tableau de bord. Un taux vaut null (affiché « — ») quand aucune candidature n'est envoyée. */
final class ChiffresSuivi
{
    /**
     * @param array<string, int> $parStatut    libellé du statut => nombre (tous les statuts, même à zéro)
     * @param array<string, int> $envoyeesParSemaine date du lundi (d/m) => candidatures envoyées, de la plus ancienne à la semaine en cours
     */
    public function __construct(
        public readonly int $total,
        public readonly int $actives,
        public readonly int $entretiens,
        public readonly int $offresRecues,
        public readonly int $refus,
        public readonly int $relancesDues,
        public readonly int $envoyees,
        public readonly int $avecReponse,
        public readonly int $entretiensAtteints,
        public readonly array $parStatut,
        public readonly array $envoyeesParSemaine,
    ) {
    }

    /** Pourcentage entier des candidatures envoyées ayant eu une réponse (Contactée, entretien, Offre reçue, Refusée). */
    public function tauxReponse(): ?int
    {
        return self::pourcentage($this->avecReponse, $this->envoyees);
    }

    /** Pourcentage entier des candidatures envoyées ayant atteint un entretien. */
    public function tauxEntretien(): ?int
    {
        return self::pourcentage($this->entretiensAtteints, $this->envoyees);
    }

    public function vide(): bool
    {
        return 0 === $this->total;
    }

    /** Résumé en texte du graphique, pour les lecteurs d'écran et les écrans sans script. */
    public function resumeSemaines(): string
    {
        $total = array_sum($this->envoyeesParSemaine);
        if (0 === $total) {
            return 'Aucune candidature envoyée sur les '.count($this->envoyeesParSemaine).' dernières semaines.';
        }
        $meilleure = max($this->envoyeesParSemaine);
        $debut = (string) array_search($meilleure, $this->envoyeesParSemaine, true);

        return sprintf(
            '%d candidature%s envoyée%s sur les %d dernières semaines ; la plus active : la semaine du %s (%d).',
            $total, $total > 1 ? 's' : '', $total > 1 ? 's' : '', count($this->envoyeesParSemaine), $debut, $meilleure,
        );
    }

    private static function pourcentage(int $partie, int $total): ?int
    {
        return 0 === $total ? null : (int) round(100 * $partie / $total);
    }
}
