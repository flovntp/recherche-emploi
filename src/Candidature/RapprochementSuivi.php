<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Offre\Offre;
use App\Offre\Ressemblance;

/**
 * Ce que le suivi sait déjà des offres affichées ou à notifier : leur propre candidature, et celle d'un poste semblable.
 * Rien n'est gardé d'un appel à l'autre (le service vit longtemps dans le processus du planificateur).
 */
final class RapprochementSuivi
{
    public function __construct(private readonly CandidatureRepository $candidatures)
    {
    }

    /**
     * Les deux tableaux sont indexés par identifiant d'offre. « semblables » : la meilleure autre candidature de même
     * entreprise et d'intitulé proche, sauf si l'offre a déjà sa propre candidature envoyée.
     *
     * @param list<Offre> $offres
     *
     * @return array{candidatures: array<int, Candidature>, semblables: array<int, Candidature>}
     */
    public function pour(array $offres): array
    {
        $resultat = ['candidatures' => [], 'semblables' => []];
        if ([] === $offres) {
            return $resultat;
        }
        $toutes = $this->candidatures->toutes();
        $liees = $this->parOffreLiee($toutes);
        $parEntreprise = $this->parEntreprise($toutes);
        foreach ($offres as $offre) {
            $id = (int) $offre->getId();
            $propre = $liees[$id] ?? null;
            if (null !== $propre) {
                $resultat['candidatures'][$id] = $propre;
                if ($propre->getStatut()->estEnvoyee()) {
                    continue;
                }
            }
            $semblable = $this->semblable($offre, $propre, $parEntreprise);
            if (null !== $semblable) {
                $resultat['semblables'][$id] = $semblable;
            }
        }

        return $resultat;
    }

    /** L'offre a déjà sa propre candidature, ou en a une semblable. */
    public function connue(Offre $offre): bool
    {
        return [] === $this->inconnues([$offre]);
    }

    /**
     * Les offres que le suivi ne connaît pas (voir connue), en une seule lecture des candidatures.
     *
     * @param list<Offre> $offres
     *
     * @return list<Offre>
     */
    public function inconnues(array $offres): array
    {
        ['candidatures' => $propres, 'semblables' => $semblables] = $this->pour($offres);
        $connues = $propres + $semblables;

        return array_values(array_filter($offres, static fn (Offre $offre): bool => !isset($connues[(int) $offre->getId()])));
    }

    /**
     * @param list<Candidature> $candidatures
     *
     * @return array<int, Candidature> par identifiant d'offre
     */
    private function parOffreLiee(array $candidatures): array
    {
        $liees = [];
        foreach ($candidatures as $candidature) {
            $offre = $candidature->getOffre();
            if (null !== $offre) {
                $liees[(int) $offre->getId()] = $candidature;
            }
        }

        return $liees;
    }

    /**
     * Range les candidatures par entreprise, avec les mots de leur intitulé : les envoyées d'abord, puis dans l'ordre reçu
     * (le tri de PHP est stable).
     *
     * @param list<Candidature> $candidatures
     *
     * @return array<array-key, list<array{candidature: Candidature, mots: list<string>}>>
     */
    private function parEntreprise(array $candidatures): array
    {
        usort($candidatures, static fn (Candidature $a, Candidature $b): int => $b->getStatut()->estEnvoyee() <=> $a->getStatut()->estEnvoyee());
        $rangees = [];
        foreach ($candidatures as $candidature) {
            $entreprise = Ressemblance::entreprise($candidature->getEntreprise());
            if ('' !== $entreprise) {
                $rangees[$entreprise][] = ['candidature' => $candidature, 'mots' => Ressemblance::mots($candidature->getIntitule())];
            }
        }

        return $rangees;
    }

    /**
     * La première candidature proche dans l'ordre de parEntreprise(), autre que celle de l'offre.
     *
     * @param array<array-key, list<array{candidature: Candidature, mots: list<string>}>> $parEntreprise
     */
    private function semblable(Offre $offre, ?Candidature $propre, array $parEntreprise): ?Candidature
    {
        $voisines = $parEntreprise[Ressemblance::entreprise($offre->getEntreprise())] ?? [];
        if ([] === $voisines) {
            return null;
        }
        $mots = Ressemblance::mots($offre->getIntitule());
        foreach ($voisines as ['candidature' => $candidature, 'mots' => $siens]) {
            if ($candidature !== $propre && Ressemblance::motsProches($mots, $siens)) {
                return $candidature;
            }
        }

        return null;
    }
}
