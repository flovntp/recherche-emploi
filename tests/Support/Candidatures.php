<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;

/** Candidatures fictives en mémoire, sans base de données. */
final class Candidatures
{
    public static function creer(StatutCandidature $statut, ?string $envoi = null, ?string $relance = null, ?string $entretien = null, string $entreprise = 'Acme'): Candidature
    {
        $candidature = new Candidature($entreprise, 'Architecte IA', $statut, new \DateTimeImmutable('2026-12-01'));
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->dateEnvoi = null === $envoi ? null : new \DateTimeImmutable($envoi);
        $donnees->dateEntretien = null === $entretien ? null : new \DateTimeImmutable($entretien);
        $candidature->decrire($donnees);
        $candidature->definirRelance(null === $relance ? null : new \DateTimeImmutable($relance));

        return $candidature;
    }
}
