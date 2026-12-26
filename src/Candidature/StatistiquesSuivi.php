<?php

declare(strict_types=1);

namespace App\Candidature;

/** Calcul pur des chiffres du tableau de bord : aucune base de données, aucune horloge (la date est passée). */
final class StatistiquesSuivi
{
    public const SEMAINES = 8;

    /** @param iterable<Candidature> $candidatures */
    public static function calculer(iterable $candidatures, \DateTimeImmutable $maintenant): ChiffresSuivi
    {
        $total = $actives = $entretiens = $offres = $refus = $relances = $envoyees = $reponses = $atteints = 0;
        $parStatut = array_fill_keys(StatutCandidature::libelles(), 0);
        $dates = [];
        foreach ($candidatures as $c) {
            $statut = $c->getStatut();
            ++$total;
            ++$parStatut[$statut->value];
            $actives += (int) $statut->estActive();
            $entretiens += (int) $statut->estEntretien();
            $offres += (int) (StatutCandidature::OffreRecue === $statut);
            $refus += (int) (StatutCandidature::Refusee === $statut);
            $relances += (int) $c->relanceDue($maintenant);
            if ($statut->estEnvoyee()) {
                ++$envoyees;
                $reponses += (int) $statut->aUneReponse();
                $atteints += (int) ($statut->aAtteintUnEntretien() || null !== $c->getDateEntretien());
                $dates[] = $c->getDateEnvoi();
            }
        }

        return new ChiffresSuivi($total, $actives, $entretiens, $offres, $refus, $relances, $envoyees, $reponses, $atteints, $parStatut, self::parSemaine($dates, $maintenant));
    }

    /**
     * @param list<?\DateTimeImmutable> $envois
     *
     * @return array<string, int> lundi de chaque semaine (d/m) => nombre d'envois
     */
    private static function parSemaine(array $envois, \DateTimeImmutable $maintenant): array
    {
        $semaines = [];
        $lundi = $maintenant->modify('monday this week')->setTime(0, 0);
        for ($i = self::SEMAINES - 1; $i >= 0; --$i) {
            $semaines[$lundi->modify("-$i weeks")->format('Y-m-d')] = 0;
        }
        foreach ($envois as $envoi) {
            $cle = $envoi?->modify('monday this week')->format('Y-m-d');
            if (null !== $cle && isset($semaines[$cle])) {
                ++$semaines[$cle];
            }
        }
        $resultat = [];
        foreach ($semaines as $cle => $nombre) {
            $resultat[(new \DateTimeImmutable($cle))->format('d/m')] = $nombre;
        }

        return $resultat;
    }
}
