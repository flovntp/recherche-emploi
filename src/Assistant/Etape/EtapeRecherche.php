<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Recherche\ExecutionRecherche;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use App\Recherche\ResultatExecution;
use App\Recherche\ZoneParDefaut;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Étape 4 : la première recherche, créée comme une recherche normale puis lancée tout de suite (ExecutionRecherche). */
class EtapeRecherche implements EtapeConfiguration
{
    public const RAYON_DEFAUT_KM = 30;
    public const RAYON_MIN_KM = 5;
    public const RAYON_MAX_KM = 200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ExecutionRecherche $execution,
        private readonly RechercheRepository $recherches,
        private readonly ZoneParDefaut $zone,
        private readonly SuiviAssistant $suivi,
        private readonly CoffreSecrets $coffre,
        private readonly ClockInterface $horloge,
    ) {
    }

    public function etape(): EtapeAssistant
    {
        return EtapeAssistant::Recherche;
    }

    public function donnees(): array
    {
        $existantes = $this->recherches->toutes();

        return [
            'derniere' => [] === $existantes ? null : $existantes[array_key_last($existantes)],
            'ville' => $this->zone->ville(),
            'rayon' => $this->zone->rayonKm() ?? self::RAYON_DEFAUT_KM,
            'detail' => $this->suivi->detail($this->etape()),
        ];
    }

    /**
     * @param string $intitules un ou plusieurs intitulés (voir Recherche::setIntitules)
     *
     * @throws ErreurAssistant aucun intitulé, ou ville manquante hors full remote
     */
    public function lancer(string $intitules, bool $remote, ?string $ville, ?int $rayonKm): ResultatExecution
    {
        $recherche = $this->creer($intitules, $remote, $ville, $rayonKm);

        set_time_limit(0);
        $resultat = $this->execution->executer($recherche, $this->horloge->now());
        $echec = [] !== $resultat->erreurs && 0 === $resultat->nouvelles;
        $this->suivi->marquer(
            $this->etape(),
            $echec ? StatutEtape::Erreur : StatutEtape::Faite,
            $echec ? $this->coffre->masquer($resultat->erreurs[0]) : null,
        );

        return $resultat;
    }

    private function creer(string $intitules, bool $remote, ?string $ville, ?int $rayonKm): Recherche
    {
        $recherche = new Recherche();
        $recherche->setIntitules([$intitules]);
        if ([] === $recherche->getIntitules()) {
            throw new ErreurAssistant('Indiquez au moins un intitulé de poste.');
        }
        $ville = null === $ville ? null : trim($ville);
        if (!$remote && ('' === $ville || null === $ville)) {
            throw new ErreurAssistant('Indiquez une ville, ou choisissez « Full remote ».');
        }
        $recherche->setRemote($remote);
        $recherche->setVille($remote ? null : $ville);
        $recherche->setRayonKm($remote ? null : max(self::RAYON_MIN_KM, min(self::RAYON_MAX_KM, $rayonKm ?? self::RAYON_DEFAUT_KM)));
        $this->em->persist($recherche);
        $this->em->flush();

        return $recherche;
    }
}
