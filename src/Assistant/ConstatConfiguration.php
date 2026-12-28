<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Configuration\CoffreSecrets;
use App\Notification\AbonnementPushRepository;
use App\Profil\StockProfil;
use App\Recherche\RechercheRepository;
use App\Reglages\StockReglages;

/**
 * Ce que l'instance contient déjà, indépendamment de l'assistant : sert à ne pas redemander une étape
 * à une instance déjà configurée à la main (fournisseur choisi, profil rempli, clé d'API, recherche, appareil abonné, jeton MCP).
 */
class ConstatConfiguration
{
    public function __construct(
        private readonly StockReglages $reglages,
        private readonly StockProfil $profil,
        private readonly RechercheRepository $recherches,
        private readonly CoffreSecrets $coffre,
        private readonly AbonnementPushRepository $abonnements,
    ) {
    }

    public function fait(EtapeAssistant $etape): bool
    {
        return match ($etape) {
            EtapeAssistant::Fournisseur => null !== $this->reglages->charger()->getFournisseurActif(),
            EtapeAssistant::Profil => !$this->profil->charger()->estVide(),
            EtapeAssistant::Sources => $this->uneSourceConfiguree(),
            EtapeAssistant::Recherche => [] !== $this->recherches->toutes(),
            EtapeAssistant::Installation => [] !== $this->abonnements->tous(),
            EtapeAssistant::Mcp => null !== $this->coffre->lire(CoffreSecrets::MCP_TOKEN),
        };
    }

    private function uneSourceConfiguree(): bool
    {
        return null !== $this->coffre->lire(CoffreSecrets::ADZUNA_APP_KEY)
            || null !== $this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET);
    }
}
