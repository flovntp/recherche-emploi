<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\EnregistreurOffres;
use App\Offre\ErreurSource;
use App\Offre\OffreBrute;
use App\Offre\RegistreSources;
use App\Offre\RegroupeLesIntitules;
use App\Offre\ResultatSource;
use App\Offre\SourceCadencee;
use App\Offre\SourceLente;
use App\Offre\SourceOffres;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/** Exécute une recherche sur toutes les sources configurées, enregistre les offres et annonce les nouvelles. */
class ExecutionRecherche
{
    public const AUCUNE_SOURCE = 'Aucune source d\'offres configurée ne peut traiter cette recherche (Remotive, Himalayas et Jobicy ne servent que le full remote) : renseignez ADZUNA_APP_ID et ADZUNA_APP_KEY (ou les identifiants France Travail, si votre application a accès à ses offres d\'emploi : l\'accès est restreint et France Travail le refuse souvent aux particuliers). Vous pouvez aussi choisir Claude dans les Réglages : l\'IA cherche alors elle-même les offres sur le web (recherche planifiée, toutes les 6 heures).';

    public function __construct(
        private readonly RegistreSources $sources,
        private readonly EnregistreurOffres $enregistreur,
        private readonly ZoneParDefaut $zone,
        private readonly EntityManagerInterface $em,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly SuiviNouveautes $suivi,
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
            foreach ($this->criteresPour($source, $criteres) as $critere) {
                try {
                    $resultat = $this->interroger($source, $critere, $sourcesLentes);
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

        $bilan = new ResultatExecution(0, array_values(array_unique($erreurs)), array_values($avecOffres), array_values($enErreur), array_values($tronquees));

        return $this->conclure($recherche, $debut, $brutes, $bilan, $sourcesLentes);
    }

    /**
     * Une source à cadence propre n'est réinterrogée que si elle est due pour ce critère, et une source lente seulement
     * dans la veille planifiée ; sinon elle ne donne que son cache, qui ne coûte rien.
     *
     * @throws ErreurSource
     */
    private function interroger(SourceOffres $source, CritereRecherche $critere, bool $sourcesLentes): ResultatSource
    {
        $aLaTrappe = $source instanceof SourceCadencee && (!$source->due($critere) || ($source instanceof SourceLente && !$sourcesLentes));

        return $aLaTrappe ? $source->enCache($critere) : $source->rechercher($critere);
    }

    /**
     * Une source qui comprend le langage naturel reçoit un seul critère, tous les intitulés reliés par « ou ».
     *
     * @param list<CritereRecherche> $criteres
     *
     * @return list<CritereRecherche>
     */
    private function criteresPour(SourceOffres $source, array $criteres): array
    {
        if (!$source instanceof RegroupeLesIntitules || count($criteres) < 2) {
            return $criteres;
        }
        $intitules = implode(' ou ', array_map(static fn (CritereRecherche $c): string => $c->intitule, $criteres));

        return [new CritereRecherche($intitules, $criteres[0]->remote, $criteres[0]->ville, $criteres[0]->rayonKm)];
    }

    /**
     * @param list<OffreBrute> $brutes
     * @param ResultatExecution $bilan le bilan des sources, dont le nombre de nouvelles est complété ici
     */
    private function conclure(Recherche $recherche, \DateTimeImmutable $debut, array $brutes, ResultatExecution $bilan, bool $passageVeille): ResultatExecution
    {
        $erreurs = $bilan->erreurs;
        $lot = $this->enregistreur->enregistrerLot($brutes, $debut);
        $nouvelles = $this->suivi->nouvellesPour($recherche, $lot->offres, $debut);
        $recherche->noterExecution($debut, count($nouvelles), [] === $erreurs ? null : implode("\n", $erreurs));
        if ($passageVeille) {
            $recherche->noterPassage($debut);
        }
        $this->em->flush();
        if ([] !== $nouvelles) {
            $this->dispatcher->dispatch(new NouvellesOffresTrouvees(count($nouvelles), $recherche, $nouvelles));
        }

        return new ResultatExecution(count($nouvelles), $erreurs, $bilan->sourcesAvecOffres, $bilan->sourcesEnErreur, $bilan->sourcesTronquees, $nouvelles, $lot->offres);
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
            $erreurs[] = 'Aucune ville : indiquez-la dans la recherche, ou choisissez la vôtre dans Événements.';

            return [];
        }
        $rayon = $recherche->getRayonKm() ?? $this->zone->rayonKm();

        return array_map(
            static fn (string $intitule): CritereRecherche => new CritereRecherche($intitule, $recherche->isRemote(), $recherche->isRemote() ? null : $ville, $recherche->isRemote() ? null : $rayon),
            $recherche->getIntitules(),
        );
    }
}
