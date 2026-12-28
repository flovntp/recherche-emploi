<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Devise\ConvertisseurEuros;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Offre;
use App\Offre\SalaireAnnuel;

/**
 * Les filtres propres à une recherche (salaire, concordance). Service sans base ni réseau propre : les taux de change
 * viennent du convertisseur injecté, et le score est donné par l'appelant (voir EvaluateurConcordance::score), nul s'il
 * n'est pas calculé.
 */
final class FiltresRecherche
{
    public function __construct(private readonly ConvertisseurEuros $convertisseur)
    {
    }

    /**
     * Le salaire de l'offre est annuel brut ; la recherche est en euros, les montants de l'offre sont donc convertis
     * (devise inconnue : comptée comme des euros ; taux indisponible : l'offre passe, on ne masque pas sur un doute).
     * Sans filtre de salaire sur la recherche, tout passe, sans conversion.
     * Une offre sans salaire passe seulement si la recherche l'accepte ; une fourchette passe si elle chevauche [min, max]
     * (une borne manquante côté recherche est ouverte ; une seule borne côté offre vaut un montant précis).
     */
    public function passeLeSalaire(Recherche $recherche, Offre $offre): bool
    {
        $min = $recherche->getSalaireMin();
        $max = $recherche->getSalaireMax();
        if (null === $min && null === $max) {
            return true;
        }
        $salaire = SalaireAnnuel::de($offre);
        $offreMin = $salaire->min ?? $salaire->max;
        $offreMax = $salaire->max ?? $salaire->min;
        if (null === $offreMin || null === $offreMax) {
            return $recherche->isInclureSansSalaire();
        }
        $offreMin = $this->convertisseur->enEuros($offreMin, $salaire->devise);
        $offreMax = $this->convertisseur->enEuros($offreMax, $salaire->devise);
        if (null === $offreMin || null === $offreMax) {
            return true;
        }

        return $offreMax >= ($min ?? 0) && (null === $max || $offreMin <= $max);
    }

    /** Vrai si l'offre doit être masquée et ne pas être notifiée : masquage demandé, seuil fixé et score calculé sous le seuil. */
    public function masqueeSousLeSeuil(Recherche $recherche, ?int $score): bool
    {
        return $recherche->isMasquerSousSeuil() && $this->sousLeSeuil($recherche->getSeuilConcordance(), $score);
    }

    /** Le score calculé est sous le seuil. Un score absent (non calculé) ou un seuil absent ne le disent jamais. */
    public function sousLeSeuil(?int $seuil, ?int $score): bool
    {
        return null !== $seuil && null !== $score && $score < $seuil;
    }

    /**
     * Retire de la liste affichée les offres dont l'analyse est sous le seuil ; sans analyse, une offre reste.
     *
     * @param list<Offre>                    $offres
     * @param array<int, AnalyseConcordance> $analyses indexées par l'identifiant de l'offre
     *
     * @return list<Offre>
     */
    public function sansSousLeSeuil(array $offres, array $analyses, ?int $seuil): array
    {
        return array_values(array_filter(
            $offres,
            fn (Offre $offre): bool => !$this->sousLeSeuil($seuil, ($analyses[$offre->getId()] ?? null)?->getScore()),
        ));
    }

    /** L'offre peut-elle être notifiée (et affichée) pour cette recherche ? */
    public function passe(Recherche $recherche, Offre $offre, ?int $score): bool
    {
        return $this->passeLeSalaire($recherche, $offre) && !$this->masqueeSousLeSeuil($recherche, $score);
    }
}
