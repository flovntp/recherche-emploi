<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;
use App\Offre\Offre;
use Doctrine\ORM\EntityManagerInterface;

/** Candidatures fictives enregistrées directement (sans MiseAJourCandidature : la date d'envoi et la date de mise à jour sont celles qu'on donne). */
final class SuiviFactice
{
    public const ENVOI = '2026-12-29';

    public static function candidature(
        EntityManagerInterface $em,
        string $entreprise,
        string $intitule,
        StatutCandidature $statut,
        ?Offre $offre = null,
        ?string $envoyeeLe = null,
        string $majLe = '2026-12-28 10:00:00',
    ): Candidature {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = $entreprise;
        $donnees->intitule = $intitule;
        $donnees->statut = $statut;
        $donnees->dateEnvoi = null === $envoyeeLe ? null : new \DateTimeImmutable($envoyeeLe);
        $candidature = new Candidature($entreprise, $intitule, $statut, new \DateTimeImmutable($majLe));
        $candidature->decrire($donnees);
        $candidature->lierOffre($offre, null);
        $em->persist($candidature);
        $em->flush();

        return $candidature;
    }
}
