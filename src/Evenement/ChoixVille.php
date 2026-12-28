<?php

declare(strict_types=1);

namespace App\Evenement;

use App\FranceTravail\GeocodeurCommune;
use App\Offre\ErreurSource;
use App\Recherche\ZoneParDefaut;
use App\Reglages\StockReglages;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Choix de la ville des événements : elle n'est gardée que si la commune existe et que France Travail répond.
 * Les événements de l'ancienne zone sont alors remplacés, sauf ceux que l'on suit.
 */
class ChoixVille
{
    public function __construct(
        private readonly GeocodeurCommune $geocodeur,
        private readonly FranceTravailEvenements $source,
        private readonly ImporteurEvenements $importeur,
        private readonly EvenementRepository $evenements,
        private readonly StockReglages $reglages,
        private readonly ZoneParDefaut $zone,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{ville: string, trouves: int}
     *
     * @throws ErreurSource ville vide ou introuvable, France Travail non connecté ou injoignable : rien n'est modifié
     */
    public function choisir(string $saisie): array
    {
        $saisie = trim($saisie);
        if ('' === $saisie) {
            throw new ErreurSource('Indiquez une ville.');
        }
        $ville = $this->geocodeur->nom($saisie);
        $bruts = $this->source->chercher($ville, $this->zone->rayonKm());

        $this->em->wrapInTransaction(function () use ($ville, $bruts): void {
            $this->reglages->charger()->setVilleParDefaut($ville);
            $this->reglages->enregistrer();
            $this->evenements->retirerNonSuivis();
            $this->importeur->importer($bruts);
        });

        return ['ville' => $ville, 'trouves' => count($bruts)];
    }
}
