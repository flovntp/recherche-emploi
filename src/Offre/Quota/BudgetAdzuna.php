<?php

declare(strict_types=1);

namespace App\Offre\Quota;

use App\Offre\Empreinte;
use App\Recherche\CritereRecherche;
use App\Recherche\RechercheRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Budget d'appels mensuel d'Adzuna (clé gratuite : 25 par mois). Le compteur en base fait foi ; chaque critère n'est
 * réinterrogé qu'après un intervalle calculé pour tenir le mois : max(24 h, 30 jours × critères actifs / quota).
 */
class BudgetAdzuna
{
    public const SOURCE = 'adzuna';
    private const JOUR = 86400;
    private const JOURS_DU_MOIS = 30;

    public function __construct(
        private readonly QuotaMensuel $compteur,
        private readonly RechercheRepository $recherches,
        private readonly ClockInterface $horloge,
        #[Autowire('%env(int:ADZUNA_APPELS_PAR_MOIS)%')] private readonly int $quota,
    ) {
    }

    public function quota(): int
    {
        return max(0, $this->quota);
    }

    public function utilises(): int
    {
        return $this->compteur->utilises(self::SOURCE);
    }

    public function atteint(): bool
    {
        return $this->utilises() >= $this->quota();
    }

    /** « 3 appels utilisés sur 25 ce mois-ci » */
    public function libelle(): string
    {
        $utilises = $this->utilises();

        return sprintf('%d %s sur %d ce mois-ci', $utilises, $utilises > 1 ? 'appels utilisés' : 'appel utilisé', $this->quota());
    }

    /** Ce critère est-il à réinterroger ? Oui s'il n'a jamais été appelé ou si l'intervalle est écoulé. */
    public function reinterrogeable(CritereRecherche $critere): bool
    {
        $dernier = $this->compteur->dernierAppel(self::SOURCE, self::cle($critere));

        return null === $dernier || $this->horloge->now()->getTimestamp() >= $dernier->getTimestamp() + $this->intervalle();
    }

    /** À appeler avant l'appel (un appel qui échoue compte aussi) ; critère vide pour le test de connexion. */
    public function noterAppel(?CritereRecherche $critere): void
    {
        $this->compteur->noterAppel(self::SOURCE);
        if (null !== $critere) {
            $this->compteur->noterAppelCritere(self::SOURCE, self::cle($critere));
        }
    }

    /** Adzuna a répondu 429 : le mois est épuisé, reprise le mois suivant. */
    public function saturer(): void
    {
        $this->compteur->saturer(self::SOURCE, $this->quota());
    }

    /** Secondes minimales entre deux appels pour un même critère. */
    public function intervalle(): int
    {
        $criteres = max(1, $this->criteresActifs());

        return (int) max(self::JOUR, ceil(self::JOURS_DU_MOIS * self::JOUR * $criteres / max(1, $this->quota())));
    }

    public static function cle(CritereRecherche $critere): string
    {
        $zone = $critere->remote ? 'remote' : Empreinte::normaliser((string) $critere->ville).'|'.($critere->rayonKm ?? 0);

        return sha1(Empreinte::normaliser($critere->intitule).'|'.$zone);
    }

    /** Critères distincts (intitulé + zone) des recherches actives. */
    private function criteresActifs(): int
    {
        $cles = [];
        foreach ($this->recherches->actives() as $recherche) {
            $remote = $recherche->isRemote();
            foreach ($recherche->getIntitules() as $intitule) {
                $cles[self::cle(new CritereRecherche($intitule, $remote, $remote ? null : $recherche->getVille(), $remote ? null : $recherche->getRayonKm()))] = true;
            }
        }

        return count($cles);
    }
}
