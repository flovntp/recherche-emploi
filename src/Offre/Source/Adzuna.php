<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Configuration\CoffreSecrets;
use App\Offre\ChercheLesOffres;
use App\Offre\OffreBrute;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Source principale : API Adzuna (app_id / app_key). En full remote, la recherche demande le mot-clé télétravail ou remote. */
final class Adzuna implements SourceOffres
{
    use ChercheLesOffres;

    public const IDENTIFIANT = 'adzuna';

    private const RESULTATS_PAR_PAGE = 50;
    private const JOURS_MAX = 30;
    private const MOTS_TELETRAVAIL = 'télétravail remote';
    private const CONTRATS = ['permanent' => 'CDI', 'contract' => 'CDD'];

    public function __construct(
        #[Autowire(service: 'adzuna.client')] private readonly HttpClientInterface $client,
        private readonly CoffreSecrets $coffre,
        #[Autowire('%env(ADZUNA_COUNTRY)%')] private readonly string $pays,
    ) {
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Adzuna';
    }

    public function estConfiguree(): bool
    {
        return null !== $this->coffre->lire(CoffreSecrets::ADZUNA_APP_ID) && null !== $this->coffre->lire(CoffreSecrets::ADZUNA_APP_KEY);
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return true;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        $reponse = $this->client->request('GET', sprintf('/v1/api/jobs/%s/search/1', rawurlencode($this->pays)), [
            'query' => $this->parametres($critere),
            'headers' => ['Accept' => 'application/json'],
        ]);
        $donnees = ReponseJson::lire($reponse, $this->nom());

        $recus = is_array($donnees['results'] ?? null) ? $donnees['results'] : [];
        $total = $donnees['count'] ?? null;

        return new ResultatSource($this->mapper($recus, $critere->remote), !is_numeric($total) || (int) $total <= count($recus));
    }

    /** @return array<string, string|int> */
    private function parametres(CritereRecherche $critere): array
    {
        $parametres = [
            'app_id' => (string) $this->coffre->lire(CoffreSecrets::ADZUNA_APP_ID),
            'app_key' => (string) $this->coffre->lire(CoffreSecrets::ADZUNA_APP_KEY),
            'what' => $critere->intitule,
            'results_per_page' => self::RESULTATS_PAR_PAGE,
            'max_days_old' => self::JOURS_MAX,
            'sort_by' => 'date',
        ];
        if ($critere->remote) {
            $parametres['what_or'] = self::MOTS_TELETRAVAIL;
        } elseif (null !== $critere->ville) {
            $parametres['where'] = $critere->ville;
            $parametres['distance'] = $critere->rayonKm ?? 0;
        }

        return $parametres;
    }

    /**
     * @param array<mixed> $resultats
     *
     * @return list<OffreBrute>
     */
    private function mapper(array $resultats, bool $remote): array
    {
        $offres = [];
        foreach ($resultats as $r) {
            if (!is_array($r) || null === ReponseJson::texte($r['id'] ?? null) || null === ReponseJson::texte($r['title'] ?? null)) {
                continue;
            }
            $offres[] = $this->offre($r, $remote);
        }

        return $offres;
    }

    /** @param array<mixed> $r */
    private function offre(array $r, bool $remote): OffreBrute
    {
        $predit = '1' === (string) ($r['salary_is_predicted'] ?? '0');
        $min = $predit ? null : $this->entier($r['salary_min'] ?? null);
        $max = $predit ? null : $this->entier($r['salary_max'] ?? null);

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: (string) ReponseJson::texte($r['id']),
            intitule: (string) ReponseJson::texte($r['title']),
            entreprise: ReponseJson::texte($r['company']['display_name'] ?? null),
            lieu: $remote ? null : ReponseJson::texte($r['location']['display_name'] ?? null),
            remote: $remote,
            contrat: self::CONTRATS[(string) ($r['contract_type'] ?? '')] ?? null,
            publieeLe: ReponseJson::date($r['created'] ?? null),
            salaireTexte: $this->texteSalaire($min, $max),
            salaireMin: $min,
            salaireMax: $max,
            url: ReponseJson::url($r['redirect_url'] ?? null),
            description: ReponseJson::texte($r['description'] ?? null),
        );
    }

    private function entier(mixed $valeur): ?int
    {
        return is_numeric($valeur) && (float) $valeur > 0 ? (int) round((float) $valeur) : null;
    }

    private function texteSalaire(?int $min, ?int $max): ?string
    {
        if (null === $min && null === $max) {
            return null;
        }
        $format = static fn (int $n): string => number_format($n, 0, ',', "\u{202F}");
        $montants = $min === $max || null === $max || null === $min ? $format($min ?? $max ?? 0) : $format($min).' – '.$format($max);

        return $montants.' € brut/an';
    }
}
