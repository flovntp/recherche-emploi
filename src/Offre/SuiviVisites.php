<?php

declare(strict_types=1);

namespace App\Offre;

use App\Reglages\StockReglages;

/**
 * « Nouvelle » = vue pour la première fois depuis la dernière visite de la liste. Une visite se termine après
 * une pause d'au moins PAUSE_SECONDES : recharger la page ou changer un filtre ne fait donc pas disparaître les nouvelles.
 */
class SuiviVisites
{
    public const PAUSE_SECONDES = 1800;

    public function __construct(private readonly StockReglages $stock)
    {
    }

    /**
     * Enregistre l'ouverture de la liste.
     *
     * @return \DateTimeImmutable|null la date à partir de laquelle une offre est « nouvelle » ; null : toutes (première visite)
     */
    public function ouvrirListe(\DateTimeImmutable $maintenant): ?\DateTimeImmutable
    {
        $reglages = $this->stock->charger();
        $dernierAcces = $reglages->getVisiteOffresDernierAcces();
        $reference = $reglages->getVisiteOffresReference();
        if (null === $dernierAcces || $maintenant->getTimestamp() - $dernierAcces->getTimestamp() >= self::PAUSE_SECONDES) {
            $reference = $dernierAcces;
        }
        $reglages->noterVisiteOffres($reference, $maintenant);
        $this->stock->enregistrer();

        return $reference;
    }
}
