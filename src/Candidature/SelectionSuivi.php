<?php

declare(strict_types=1);

namespace App\Candidature;

/** Filtres de /suivi (paramètres d'URL) : un statut, ou un des regroupements du tableau de bord. */
final class SelectionSuivi
{
    public const ACTIVES = 'actives';
    public const ENTRETIENS = 'entretiens';
    public const RELANCES = 'relances';
    public const FILTRES = [self::ACTIVES, self::ENTRETIENS, self::RELANCES];

    /**
     * @param list<Candidature> $candidatures
     *
     * @return list<Candidature>
     */
    public static function appliquer(array $candidatures, ?StatutCandidature $statut, ?string $filtre, \DateTimeImmutable $maintenant): array
    {
        return array_values(array_filter($candidatures, static function (Candidature $c) use ($statut, $filtre, $maintenant): bool {
            if (null !== $statut && $c->getStatut() !== $statut) {
                return false;
            }

            return match ($filtre) {
                self::ACTIVES => $c->getStatut()->estActive(),
                self::ENTRETIENS => $c->getStatut()->estEntretien(),
                self::RELANCES => $c->relanceDue($maintenant),
                default => true,
            };
        }));
    }

    public static function filtreValide(?string $filtre): ?string
    {
        return in_array($filtre, self::FILTRES, true) ? $filtre : null;
    }
}
