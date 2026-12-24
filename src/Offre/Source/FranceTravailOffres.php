<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\FranceTravail\GeocodeurCommune;
use App\FranceTravail\JetonFranceTravail;
use App\Offre\DetecteurTeletravail;
use App\Offre\ChercheLesOffres;
use App\Offre\OffreBrute;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Connecteur optionnel : API France Travail « Offres d'emploi v2 » (accès restreint), actif seulement si
 * FRANCE_TRAVAIL_CLIENT_ID et FRANCE_TRAVAIL_CLIENT_SECRET sont fournis. En full remote, pas de zone :
 * recherche par mot-clé puis filtre sur le télétravail dans l'annonce.
 */
final class FranceTravailOffres implements SourceOffres
{
    use ChercheLesOffres;

    public const IDENTIFIANT = 'france_travail';

    private const CHEMIN = '/partenaire/offresdemploi/v2/offres/search';
    private const PLAGE = '0-49';
    private const JOURS_MAX = 31;
    private const MOT_TELETRAVAIL = 'télétravail';

    public function __construct(
        #[Autowire(service: 'france_travail.client')] private readonly HttpClientInterface $client,
        private readonly JetonFranceTravail $jeton,
        private readonly GeocodeurCommune $geocodeur,
        #[Autowire('%env(FRANCE_TRAVAIL_SCOPES)%')] private readonly string $scopes,
    ) {
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'France Travail';
    }

    public function estConfiguree(): bool
    {
        return $this->jeton->estConfigure();
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return true;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        $reponse = $this->client->request('GET', self::CHEMIN, [
            'query' => $this->parametres($critere),
            'auth_bearer' => $this->jeton->jeton($this->scopes),
            'headers' => ['Accept' => 'application/json'],
        ]);
        $donnees = ReponseJson::lire($reponse, $this->nom());

        $recus = is_array($donnees['resultats'] ?? null) ? $donnees['resultats'] : [];
        $offres = [];
        foreach ($recus as $r) {
            $offre = is_array($r) ? $this->offre($r, $critere->remote) : null;
            if (null !== $offre && (!$critere->remote || $offre->remote)) {
                $offres[] = $offre;
            }
        }

        return new ResultatSource($offres, $this->estComplet($reponse, count($recus)));
    }

    /** Réponse partielle : code 206, ou en-tête Content-Range « offres 0-49/1234 » dont le total dépasse le reçu. */
    private function estComplet(ResponseInterface $reponse, int $recus): bool
    {
        if (206 === $reponse->getStatusCode()) {
            return false;
        }
        $plage = $reponse->getHeaders(false)['content-range'][0] ?? '';

        return 1 !== preg_match('#/(\d+)\s*$#', $plage, $m) || (int) $m[1] <= $recus;
    }

    /** @return array<string, string|int> */
    private function parametres(CritereRecherche $critere): array
    {
        $parametres = [
            'motsCles' => $critere->remote ? $critere->intitule.' '.self::MOT_TELETRAVAIL : $critere->intitule,
            'range' => self::PLAGE,
            'publieeDepuis' => self::JOURS_MAX,
            'sort' => 1,
        ];
        if (!$critere->remote && null !== $critere->ville) {
            $parametres['commune'] = $this->geocodeur->codeInsee($critere->ville);
            $parametres['distance'] = $critere->rayonKm ?? 0;
        }

        return $parametres;
    }

    /** @param array<mixed> $r */
    private function offre(array $r, bool $rechercheRemote): ?OffreBrute
    {
        $id = ReponseJson::texte($r['id'] ?? null);
        $intitule = ReponseJson::texte($r['intitule'] ?? null);
        if (null === $id || null === $intitule) {
            return null;
        }
        $description = ReponseJson::texte($r['description'] ?? null);
        $remote = $rechercheRemote && DetecteurTeletravail::dans($intitule, (string) $description);

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: $id,
            intitule: $intitule,
            entreprise: ReponseJson::texte($r['entreprise']['nom'] ?? null),
            lieu: $remote ? null : ReponseJson::texte($r['lieuTravail']['libelle'] ?? null),
            remote: $remote,
            contrat: ReponseJson::texte($r['typeContrat'] ?? null),
            publieeLe: ReponseJson::date($r['dateCreation'] ?? null),
            salaireTexte: ReponseJson::texte($r['salaire']['libelle'] ?? null),
            url: ReponseJson::url($r['origineOffre']['urlOrigine'] ?? null),
            description: $description,
        );
    }
}
