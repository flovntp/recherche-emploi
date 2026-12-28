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
 * réinterrogé qu'après un intervalle calculé pour tenir le mois (voir intervalle()), d'au moins 4 h.
 */
class BudgetAdzuna
{
    public const SOURCE = 'adzuna';
    private const JOUR = 86400;
    private const HEURE = 3600;
    private const HEURES_PAR_JOUR = 24;
    /** De 7 h à 22 h, heure de Paris : le reste est la pause de nuit. */
    private const HEURES_DE_JOUR_PAR_JOUR = 15;
    /** Jamais plus d'un appel toutes les 4 h pour un même critère, même avec un gros quota. */
    private const PLANCHER = 4 * self::HEURE;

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

    /**
     * Secondes minimales entre deux appels pour un même critère : max(4 h, ce qu'il faut pour tenir le quota).
     *
     * Les appels n'ont lieu que pendant 15 h de jour par jour (pause de nuit, voir PauseDeNuit). Les heures de jour restantes
     * du mois sont réparties entre les appels restants, puis entre les critères actifs : chaque critère reçoit
     * (heures de jour restantes × critères ÷ appels restants), converti en temps réel (× 24/15, car la nuit passe aussi).
     * Cela se réduit à (temps restant du mois × critères ÷ appels restants). L'intervalle est recalculé à chaque appel : un
     * mois peu entamé ralentit, une fin de mois avec du quota restant accélère, sans jamais passer sous 4 h.
     * Exemple : 25 appels, un critère, début de mois → environ 29 h, soit un jour ; 1000 appels → le plancher de 4 h.
     */
    public function intervalle(): int
    {
        $criteres = max(1, $this->criteresActifs());
        $restants = max(1, $this->quota() - $this->utilises());
        $heuresDeJour = self::HEURES_DE_JOUR_PAR_JOUR * $this->joursRestants();
        $enTempsReel = $heuresDeJour * self::HEURE * $criteres / $restants * (self::HEURES_PAR_JOUR / self::HEURES_DE_JOUR_PAR_JOUR);

        return (int) max(self::PLANCHER, ceil(round($enTempsReel, 3)));
    }

    /** Jours (fractionnaires) entre maintenant et le début du mois suivant. */
    private function joursRestants(): float
    {
        $maintenant = $this->horloge->now();
        $finDuMois = $maintenant->modify('first day of next month midnight');

        return ($finDuMois->getTimestamp() - $maintenant->getTimestamp()) / self::JOUR;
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
