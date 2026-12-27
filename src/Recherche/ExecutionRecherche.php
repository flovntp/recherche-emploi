<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\EnregistreurOffres;
use App\Offre\ErreurSource;
use App\Offre\OffreBrute;
use App\Offre\RegistreSources;
use App\Offre\SourceLente;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/** Exécute une recherche sur toutes les sources configurées, enregistre les offres et annonce les nouvelles. */
class ExecutionRecherche
{
    public const AUCUNE_SOURCE = 'Aucune source d\'offres configurée ne peut traiter cette recherche (Remotive, Himalayas et Jobicy ne servent que le full remote) : renseignez ADZUNA_APP_ID et ADZUNA_APP_KEY (ou les identifiants France Travail, si votre application a accès à ses offres d\'emploi : l\'accès est restreint et France Travail le refuse souvent aux particuliers). Vous pouvez aussi choisir Claude dans les Réglages : l\'IA cherche alors elle-même les offres sur le web (recherche planifiée, une fois par jour).';

    public function __construct(
        private readonly RegistreSources $sources,
        private readonly EnregistreurOffres $enregistreur,
        private readonly ZoneParDefaut $zone,
        private readonly EntityManagerInterface $em,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @param \DateTimeImmutable $debut        date de l'exécution : sert de « vue le » pour toutes les offres du lot
     * @param bool               $sourcesLentes vrai seulement dans la veille planifiée : les sources lentes (recherche par
     *                                          l'IA, plusieurs minutes) y sont interrogées ; sinon elles ne donnent que leur cache
     */
    public function executer(Recherche $recherche, \DateTimeImmutable $debut, bool $sourcesLentes = false): ResultatExecution
    {
        $erreurs = [];
        $brutes = [];
        $avecOffres = [];
        $enErreur = [];
        $tronquees = [];
        $criteres = $this->criteres($recherche, $erreurs);
        $utiles = $this->sources->configureesPour($criteres);
        foreach ($utiles as $id => $source) {
            foreach ($criteres as $critere) {
                try {
                    $resultat = $source instanceof SourceLente && !$sourcesLentes ? $source->enCache($critere) : $source->rechercher($critere);
                } catch (ErreurSource $e) {
                    $erreurs[] = $e->getMessage();
                    $enErreur[$id] = $id;
                    continue;
                }
                $brutes = [...$brutes, ...$resultat->offres];
                if ([] !== $resultat->offres) {
                    $avecOffres[$id] = $id;
                }
                if (!$resultat->complet) {
                    $tronquees[$id] = $id;
                }
            }
        }
        // Aucune source configurée ne sait traiter cette recherche (ex. ville + rayon avec seulement Remotive).
        if ([] === $utiles && ([] !== $criteres || [] === $this->sources->configurees())) {
            $erreurs[] = self::AUCUNE_SOURCE;
        }

        return $this->conclure($recherche, $debut, $brutes, new ResultatExecution(0, array_values(array_unique($erreurs)), array_values($avecOffres), array_values($enErreur), array_values($tronquees)));
    }

    /**
     * @param list<OffreBrute> $brutes
     * @param ResultatExecution $bilan le bilan des sources, dont le nombre de nouvelles est complété ici
     */
    private function conclure(Recherche $recherche, \DateTimeImmutable $debut, array $brutes, ResultatExecution $bilan): ResultatExecution
    {
        $erreurs = $bilan->erreurs;
        $nouvelles = $this->enregistreur->enregistrer($brutes, $debut);
        $recherche->noterExecution($debut, $nouvelles, [] === $erreurs ? null : implode("\n", $erreurs));
        $this->em->flush();
        if ($nouvelles > 0) {
            $this->dispatcher->dispatch(new NouvellesOffresTrouvees($nouvelles, $recherche));
        }

        return new ResultatExecution($nouvelles, $erreurs, $bilan->sourcesAvecOffres, $bilan->sourcesEnErreur, $bilan->sourcesTronquees);
    }

    /**
     * Un critère par intitulé. Ville et rayon manquants : valeurs par défaut des Réglages.
     *
     * @param list<string> $erreurs reçoit l'erreur « aucune ville » le cas échéant
     *
     * @return list<CritereRecherche>
     */
    private function criteres(Recherche $recherche, array &$erreurs): array
    {
        $ville = $recherche->getVille() ?? $this->zone->ville();
        if (!$recherche->isRemote() && null === $ville) {
            $erreurs[] = 'Aucune ville : indiquez-la dans la recherche ou dans les valeurs par défaut.';

            return [];
        }
        $rayon = $recherche->getRayonKm() ?? $this->zone->rayonKm();

        return array_map(
            static fn (string $intitule): CritereRecherche => new CritereRecherche($intitule, $recherche->isRemote(), $recherche->isRemote() ? null : $ville, $recherche->isRemote() ? null : $rayon),
            $recherche->getIntitules(),
        );
    }
}
