<?php

declare(strict_types=1);

namespace App\Evenement;

use App\FranceTravail\DroitNonAccorde;
use App\FranceTravail\GeocodeurCommune;
use App\FranceTravail\JetonFranceTravail;
use App\Offre\ErreurSource;
use App\Offre\Source\ReponseJson;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Connecteur « Mes évènements emploi » de France Travail (API ouverte, mêmes identifiants que les offres).
 * Recherche en POST : position et rayon dans le corps. Le chemin et les scopes se règlent par l'environnement.
 */
class FranceTravailEvenements
{
    public const SOURCE = 'france_travail';

    private const DEFAUT_RAYON_KM = 30;
    private const TAILLE_PAGE = 100;
    private const API = 'l\'API « Mes évènements emploi »';
    private const LIEU_A_DISTANCE = 'À distance';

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
     * Vérifie seulement que le droit « événements » est accordé (jeton de leur scope), sans ville ni recherche.
     *
     * @throws DroitNonAccorde les événements ne sont pas accordés à l'application
     * @throws ErreurSource    identifiants refusés ou service injoignable
     */
    public function verifierDroit(): void
    {
        $this->jeton->jeton($this->scopes, self::API);
    }

    /**
     * @return list<EvenementBrut>
     *
     * @throws ErreurSource source non configurée, injoignable ou en erreur
     */
    public function chercher(string $ville, ?int $rayonKm): array
    {
        $centre = $this->geocodeur->centre($ville);
        $reponse = $this->client->request('POST', $this->chemin, [
            'query' => ['size' => self::TAILLE_PAGE],
            'json' => [
                'dateDebut' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
                'latitude' => $centre['latitude'],
                'longitude' => $centre['longitude'],
                'rayon' => $rayonKm ?? self::DEFAUT_RAYON_KM,
            ],
            'auth_bearer' => $this->jeton->jeton($this->scopes, self::API),
            'headers' => ['Accept' => 'application/json'],
        ]);
        $liste = ReponseJson::lire($reponse, 'France Travail (événements)')['content'] ?? [];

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
        $titre = ReponseJson::texte($e['titre'] ?? null);
        $date = ReponseJson::date($e['dateEvenement'] ?? null);
        if (null === $id || null === $titre || null === $date) {
            return null;
        }

        return new EvenementBrut(
            source: self::SOURCE,
            idExterne: $id,
            titre: $titre,
            type: TypeEvenement::depuisLibelle((string) ReponseJson::texte($e['type'] ?? null)),
            date: $date->setTimezone(new \DateTimeZone(date_default_timezone_get())),
            lieu: $this->lieu($e),
            url: ReponseJson::url($e['urlDetailEvenement'] ?? null),
        );
    }

    /** @param array<mixed> $e */
    private function lieu(array $e): ?string
    {
        $ville = ReponseJson::texte($e['ville'] ?? null);
        if (null === $ville) {
            return $this->aDistance($e) ? self::LIEU_A_DISTANCE : null;
        }
        $codePostal = ReponseJson::texte($e['codePostal'] ?? null);

        return null === $codePostal ? $ville : $ville.' ('.$codePostal.')';
    }

    /** @param array<mixed> $e */
    private function aDistance(array $e): bool
    {
        $modalites = is_array($e['modalites'] ?? null) ? $e['modalites'] : [];
        foreach ($modalites as $modalite) {
            if (is_string($modalite) && str_contains(mb_strtolower($modalite), 'distance')) {
                return true;
            }
        }

        return false;
    }
}
