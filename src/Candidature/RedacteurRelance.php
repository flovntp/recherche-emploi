<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Ia\ConsigneSecurite;
use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use App\Profil\Normalisation;
use App\Profil\StockProfil;

/** Brouillon de relance rédigé par l'IA : un texte à relire et à copier, jamais envoyé. */
class RedacteurRelance
{
    private const SCHEMA = ['type' => 'object', 'required' => ['brouillon'], 'properties' => ['brouillon' => ['type' => 'string']]];

    public function __construct(
        private readonly RegistreFournisseurs $ia,
        private readonly StockProfil $stockProfil,
    ) {
    }

    /** @throws ErreurFournisseur IA absente, en échec ou réponse inutilisable */
    public function brouillon(Candidature $candidature, \DateTimeImmutable $maintenant): string
    {
        $reponse = $this->ia->actif()->demander($this->prompt($candidature, $maintenant), self::SCHEMA);

        return Normalisation::chaine($reponse['brouillon'] ?? null) ?? throw new ErreurFournisseur('L\'IA n\'a pas rédigé de brouillon : réessayez.');
    }

    private function prompt(Candidature $candidature, \DateTimeImmutable $maintenant): string
    {
        $langue = $candidature->getVariante()?->getLangue();
        $consigne = null === $langue
            ? 'Écris en français.'
            : sprintf('Écris dans la langue de l\'annonce (code ou nom : « %s »).', $langue);
        $contexte = [
            'entreprise' => $candidature->getEntreprise(),
            'poste' => $candidature->getIntitule(),
            'statut' => $candidature->getStatut()->value,
            'date_envoi' => $candidature->getDateEnvoi()?->format('Y-m-d'),
            'date_entretien' => $candidature->getDateEntretien()?->format('Y-m-d H:i'),
            'contact' => $candidature->getContact(),
            'aujourd_hui' => $maintenant->format('Y-m-d'),
            'historique' => array_map(
                static fn (Echange $e): string => $e->getSurvenuLe()->format('Y-m-d').' : '.$e->getTexte(),
                array_reverse($candidature->getEchanges()->toArray()),
            ),
        ];

        return 'Tu rédiges un court message de relance (e-mail, 4 à 6 phrases) pour une candidature, selon son statut : '
            .'relance polie après l\'envoi, remerciement après un entretien, confirmation de disponibilité, etc. '
            .'Texte brut, avec formule d\'appel et de politesse, sans objet ni coordonnées ; n\'invente aucun fait absent des données. '
            .ConsigneSecurite::DONNEES_EXTERNES
            .$consigne.' Signe avec le nom : « '.($this->stockProfil->charger()->getNomComplet() ?? 'le candidat').' ». '
            ."Réponds par : brouillon (le texte du message).\n\nCandidature :\n"
            .json_encode($contexte, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
