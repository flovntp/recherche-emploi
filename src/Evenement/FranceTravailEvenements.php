<?php

declare(strict_types=1);

namespace App\Evenement;

use App\FranceTravail\GeocodeurCommune;
use App\FranceTravail\JetonFranceTravail;
use App\Offre\ErreurSource;
use App\Offre\Source\ReponseJson;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Connecteur « Mes Évènements Emploi » de France Travail (API ouverte, mêmes identifiants que les offres).
 * Le chemin et les scopes se règlent par l'environnement : ils se lisent sur la fiche de l'API après souscription.
 */
class FranceTravailEvenements
{
    public const SOURCE = 'france_travail';

    private const DEFAUT_RAYON_KM = 30;

    public function __construct(
        #[Autowire(service: 'france_travail.client')] private readonly HttpClientInterface $client,
        private readonly JetonFranceTravail $jeton,
        private readonly GeocodeurCommune $geocodeur,
        #[Autowire('%env(FRANCE_TRAVAIL_EVENTS_SCOPES)%')] private readonly string $scopes,
        #[Autowire('%env(FRANCE_TRAVAIL_EVENTS_PATH)%')] private readonly string $chemin,
    ) {
    }

    public function estConfiguree(): bool
    {
        return $this->jeton->estConfigure();
    }

    /**
     * @return list<EvenementBrut>
     *
     * @throws ErreurSource source non configurée, injoignable ou en erreur
     */
    public function chercher(string $ville, ?int $rayonKm): array
    {
        $reponse = $this->client->request('GET', $this->chemin, [
            'query' => ['commune' => $this->geocodeur->codeInsee($ville), 'distance' => $rayonKm ?? self::DEFAUT_RAYON_KM],
            'auth_bearer' => $this->jeton->jeton($this->scopes),
            'headers' => ['Accept' => 'application/json'],
        ]);
        $donnees = ReponseJson::lire($reponse, 'France Travail (événements)');
        $liste = $donnees['evenements'] ?? $donnees['resultats'] ?? $donnees;

        $evenements = [];
        foreach (is_array($liste) ? $liste : [] as $e) {
            $brut = is_array($e) ? $this->evenement($e) : null;
            if (null !== $brut) {
                $evenements[] = $brut;
            }
        }

        return $evenements;
    }

    /** @param array<mixed> $e */
    private function evenement(array $e): ?EvenementBrut
    {
        $id = ReponseJson::texte($e['id'] ?? null);
        $titre = ReponseJson::texte($e['titre'] ?? $e['intitule'] ?? null);
        $date = ReponseJson::date($e['dateDebut'] ?? $e['date'] ?? null);
        if (null === $id || null === $titre || null === $date) {
            return null;
        }
        $lieu = $e['lieu'] ?? null;

        return new EvenementBrut(
            source: self::SOURCE,
            idExterne: $id,
            titre: $titre,
            type: TypeEvenement::depuisLibelle((string) ReponseJson::texte($e['typeEvenement'] ?? $e['type'] ?? null)),
            date: $date,
            lieu: is_array($lieu) ? ReponseJson::texte($lieu['libelle'] ?? $lieu['ville'] ?? null) : ReponseJson::texte($lieu),
            url: ReponseJson::url($e['url'] ?? $e['lien'] ?? null),
        );
    }
}
