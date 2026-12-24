<?php

declare(strict_types=1);

namespace App\Evenement;

use App\Offre\Empreinte;
use App\Offre\ErreurSource;
use App\Recherche\RechercheRepository;
use App\Recherche\ZoneParDefaut;

/** Récupère les événements emploi pour la zone des recherches « ville + rayon » actives (ou la zone par défaut). */
class ActualisationEvenements
{
    public const NON_CONFIGUREE = 'Événements : source non configurée (FRANCE_TRAVAIL_CLIENT_ID et FRANCE_TRAVAIL_CLIENT_SECRET manquent).';
    public const AUCUNE_ZONE = 'Événements : aucune ville à explorer. Créez une recherche « ville + rayon » ou indiquez une ville par défaut.';

    public function __construct(
        private readonly FranceTravailEvenements $source,
        private readonly ImporteurEvenements $importeur,
        private readonly RechercheRepository $recherches,
        private readonly ZoneParDefaut $zoneParDefaut,
    ) {
    }

    /** @return array{crees: int, erreurs: list<string>} */
    public function actualiser(): array
    {
        if (!$this->source->estConfiguree()) {
            return ['crees' => 0, 'erreurs' => [self::NON_CONFIGUREE]];
        }
        $zones = $this->zones();
        if ([] === $zones) {
            return ['crees' => 0, 'erreurs' => [self::AUCUNE_ZONE]];
        }
        $crees = 0;
        $erreurs = [];
        foreach ($zones as [$ville, $rayon]) {
            try {
                $crees += $this->importeur->importer($this->source->chercher($ville, $rayon));
            } catch (ErreurSource $e) {
                $erreurs[] = $e->getMessage();
            }
        }

        return ['crees' => $crees, 'erreurs' => array_values(array_unique($erreurs))];
    }

    /** @return list<array{0: string, 1: ?int}> couples (ville, rayon) sans doublon */
    public function zones(): array
    {
        $zones = [];
        foreach ($this->recherches->actives() as $recherche) {
            $ville = $recherche->getVille() ?? $this->zoneParDefaut->ville();
            if ($recherche->isRemote() || null === $ville) {
                continue;
            }
            $rayon = $recherche->getRayonKm() ?? $this->zoneParDefaut->rayonKm();
            $zones[Empreinte::normaliser($ville).'|'.$rayon] = [$ville, $rayon];
        }

        $parDefaut = $this->zoneParDefaut->ville();
        if ([] === $zones && null !== $parDefaut) {
            return [[$parDefaut, $this->zoneParDefaut->rayonKm()]];
        }

        return array_values($zones);
    }
}
