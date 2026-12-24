<?php

declare(strict_types=1);

namespace App\Candidature;

/** Règle de la relance prévue : pure, sans base de données ni horloge. */
final class PlanRelance
{
    public const DELAI_DEFAUT_JOURS = 7;
    public const DELAI_MAX_JOURS = 90;

    /**
     * Pas de relance pour Refusée, Offre reçue ni À envoyer. Sinon une date déjà prévue est gardée ;
     * à défaut, une candidature Envoyée avec sa date d'envoi se relance après le délai.
     */
    public static function resoudre(StatutCandidature $statut, ?\DateTimeImmutable $envoi, ?\DateTimeImmutable $prevue, int $delaiJours): ?\DateTimeImmutable
    {
        if (!$statut->relancable()) {
            return null;
        }
        if (null !== $prevue) {
            return $prevue;
        }

        return StatutCandidature::Envoyee === $statut && null !== $envoi ? $envoi->modify(sprintf('+%d days', $delaiJours)) : null;
    }
}
