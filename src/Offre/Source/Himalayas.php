<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\Empreinte;
use App\Offre\OffreBrute;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Offres en télétravail de Himalayas (API JSON publique, sans clé). Une recherche par mot-clé et par pays (France, qui
 * inclut les postes « worldwide »), gardée 6 h en cache. Conditions d'usage : lien visible vers l'annonce sur himalayas.app,
 * lien de candidature repris tel quel, pas de redistribution, offres expirées retirées.
 *
 * ATTENTION : la documentation (https://himalayas.app/api.md) n'a pas pu être lue lors de l'écriture ; chemin, paramètres
 * et noms de champs ci-dessous viennent de la mémoire de l'auteur. Ils sont isolés dans des constantes pour être corrigés
 * facilement, et la fixture tests/Fixtures/himalayas/recherche.json porte la même réserve.
 */
final class Himalayas extends SourceTeletravail
{
    public const IDENTIFIANT = 'himalayas';

    private const CHEMIN_RECHERCHE = '/jobs/api/search';
    private const PARAM_MOT_CLE = 'q';
    private const PARAM_PAYS = 'country';
    private const PAYS = 'FR';
    private const PARAM_TRI = 'sort';
    private const TRI = 'recent';
    private const CHAMP_LISTE = 'jobs';
    private const DUREE_CACHE = 21600;
    private const TYPES = [
        'full time' => 'Temps plein',
        'part time' => 'Temps partiel',
        'contractor' => 'Freelance',
        'contract' => 'Contrat',
        'temporary' => 'Contrat',
        'intern' => 'Stage',
    ];

    public function __construct(
        #[Autowire(service: 'himalayas.client')] private readonly HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] CacheItemPoolInterface $cache,
        #[Autowire('%env(bool:HIMALAYAS_ENABLED)%')] bool $active,
        private readonly ClockInterface $horloge,
    ) {
        parent::__construct($cache, $active);
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Himalayas';
    }

    protected function cleCache(CritereRecherche $critere): string
    {
        return 'himalayas.'.sha1(Empreinte::normaliser($critere->intitule));
    }

    protected function dureeCache(): int
    {
        return self::DUREE_CACHE;
    }

    /** @return list<OffreBrute> */
    protected function telecharger(CritereRecherche $critere): array
    {
        $reponse = $this->client->request('GET', self::CHEMIN_RECHERCHE, ['query' => [
            self::PARAM_MOT_CLE => $critere->intitule,
            self::PARAM_PAYS => self::PAYS,
            self::PARAM_TRI => self::TRI,
        ]]);
        $donnees = ReponseJson::lire($reponse, $this->nom());
        $offres = [];
        foreach (is_array($donnees[self::CHAMP_LISTE] ?? null) ? $donnees[self::CHAMP_LISTE] : [] as $job) {
            $offre = is_array($job) ? $this->offre($job) : null;
            if (null !== $offre && (null === $offre->expireLe || $offre->expireLe > $this->horloge->now())) {
                $offres[] = $offre;
            }
        }

        return $offres;
    }

    /** @param array<mixed> $job */
    private function offre(array $job): ?OffreBrute
    {
        $titre = ReponseJson::texte($job['title'] ?? null);
        $page = ReponseJson::url($job['guid'] ?? null);
        $candidature = ReponseJson::url($job['applicationLink'] ?? null);
        if (null === $titre || (null === $page && null === $candidature)) {
            return null;
        }
        $periode = mb_strtolower((string) ($job['salaryPeriod'] ?? 'annual'));
        $min = TexteSalaire::versAnnuel($job['minSalary'] ?? null, $periode);
        $max = TexteSalaire::versAnnuel($job['maxSalary'] ?? null, $periode);

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: sha1((string) ($page ?? $candidature)),
            intitule: $titre,
            entreprise: ReponseJson::texte($job['companyName'] ?? null),
            remote: true,
            contrat: self::TYPES[mb_strtolower((string) ($job['employmentType'] ?? ''))] ?? null,
            publieeLe: ReponseJson::date($job['pubDate'] ?? null),
            salaireTexte: TexteSalaire::depuisPeriode($job['minSalary'] ?? null, $job['maxSalary'] ?? null, ReponseJson::texte($job['currency'] ?? null), $periode),
            salaireMin: $min,
            salaireMax: $max,
            url: $page ?? $candidature,
            description: $this->description($job, $page, $candidature),
            expireLe: ReponseJson::date($job['expiryDate'] ?? null),
            texteComplet: ReponseJson::texteLong($job['description'] ?? null),
            salaireDevise: TexteSalaire::devise($job['currency'] ?? null),
        );
    }

    /**
     * Résumé de l'annonce ; le lien de candidature de Himalayas est repris tel quel quand il diffère de la page de l'annonce.
     *
     * @param array<mixed> $job
     */
    private function description(array $job, ?string $page, ?string $candidature): ?string
    {
        $texte = ReponseJson::texte($job['excerpt'] ?? null) ?? ReponseJson::texte($job['description'] ?? null);
        if (null !== $page && null !== $candidature && $page !== $candidature) {
            $texte = trim((string) $texte."\nPostuler : ".$candidature);
        }

        return '' === (string) $texte ? null : $texte;
    }
}
