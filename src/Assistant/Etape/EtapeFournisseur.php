<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\CarteFournisseur;
use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Ia\RegistreFournisseurs;
use App\Ia\ResultatTest;
use App\Reglages\StockReglages;

/** Étape 1 : choisir l'agent d'IA, le détecter, enregistrer son jeton et le tester (RegistreFournisseurs, testerConnexion). */
class EtapeFournisseur implements EtapeConfiguration
{
    public function __construct(
        private readonly RegistreFournisseurs $registre,
        private readonly DetecteurAgent $detecteur,
        private readonly StockReglages $reglages,
        private readonly CoffreSecrets $coffre,
        private readonly SuiviAssistant $suivi,
    ) {
    }

    public function etape(): EtapeAssistant
    {
        return EtapeAssistant::Fournisseur;
    }

    public function donnees(): array
    {
        $actif = $this->reglages->charger()->getFournisseurActif();
        $cartes = [];
        foreach ($this->registre->tous() as $identifiant => $fournisseur) {
            $consigne = ConsignesAgents::pour($identifiant);
            $cartes[] = new CarteFournisseur(
                $identifiant,
                $fournisseur->nom(),
                $fournisseur->disponible(),
                $this->detecteur->version($fournisseur),
                $this->detecteur->attendu($fournisseur),
                $consigne['explication'],
                $consigne['commandes'],
                $consigne['secret'],
                null === $consigne['secret'] ? null : $this->coffre->etat($consigne['secret']),
                $identifiant === $actif,
                $consigne['libelles'] ?? [],
            );
        }

        return ['cartes' => $cartes, 'detail' => $this->suivi->detail($this->etape())];
    }

    /**
     * Enregistre le jeton saisi (Claude, Mistral), fait de cet agent le fournisseur actif puis teste la connexion.
     * Le résultat est gardé comme état de l'étape ; le message est débarrassé de tout secret.
     *
     * @throws ErreurAssistant agent inconnu
     */
    public function tester(string $identifiant, string $secretSaisi): ResultatTest
    {
        $fournisseur = $this->registre->trouver($identifiant) ?? throw new ErreurAssistant('Agent d\'IA inconnu.');
        $nomSecret = ConsignesAgents::secret($identifiant);
        if (null !== $nomSecret && '' !== trim($secretSaisi)) {
            $this->coffre->enregistrer($nomSecret, $secretSaisi);
        }
        $this->reglages->charger()->setFournisseurActif($identifiant);
        $this->reglages->enregistrer();

        set_time_limit(0);
        $resultat = $fournisseur->testerConnexion();
        $message = $this->coffre->masquer($resultat->message);
        $this->suivi->marquer($this->etape(), $resultat->reussi ? StatutEtape::Faite : StatutEtape::Erreur, $resultat->reussi ? null : $message);

        return new ResultatTest($resultat->reussi, $message);
    }
}
