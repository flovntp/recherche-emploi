<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\OffreBrute;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Offres en télétravail de Jobicy (API publique sans clé, 30 requêtes/s par IP, synchro d'au plus une par heure conseillée).
 * Un seul appel, liste gardée 6 h et filtrée localement par intitulé. Endpoint historique v2 (vérifié, il répond) ; le
 * nouvel endpoint /api/jobs annoncé n'a pas pu être vérifié. Mention obligatoire : « via Jobicy », lien vers la page
 * de l'annonce sur Jobicy, offres jamais présentées comme les nôtres.
 */
final class Jobicy extends SourceTeletravail
{
    public const IDENTIFIANT = 'jobicy';

    private const CHEMIN = '/api/v2/remote-jobs';
    private const NOMBRE = 50;
    private const ZONE = 'france';
    private const CLE_CACHE = 'jobicy.offres';
    private const DUREE_CACHE = 21600;
    private const TYPES = [
        'full-time' => 'Temps plein',
        'part-time' => 'Temps partiel',
        'contract' => 'Contrat',
        'freelance' => 'Freelance',
        'internship' => 'Stage',
    ];

    public function __construct(
        #[Autowire(service: 'jobicy.client')] private readonly HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] CacheItemPoolInterface $cache,
        #[Autowire('%env(bool:JOBICY_ENABLED)%')] bool $active,
    ) {
        parent::__construct($cache, $active);
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Jobicy';
    }

    protected function cleCache(CritereRecherche $critere): string
    {
        return self::CLE_CACHE;
    }

    protected function dureeCache(): int
    {
        return self::DUREE_CACHE;
    }

    /** @return list<OffreBrute> */
    protected function telecharger(CritereRecherche $critere): array
    {
        $reponse = $this->client->request('GET', self::CHEMIN, ['query' => ['count' => self::NOMBRE, 'geo' => self::ZONE]]);
        $donnees = ReponseJson::lire($reponse, $this->nom());
        $offres = [];
        foreach (is_array($donnees['jobs'] ?? null) ? $donnees['jobs'] : [] as $job) {
            $offre = is_array($job) ? $this->offre($job) : null;
            if (null !== $offre) {
                $offres[] = $offre;
            }
        }

        return $offres;
    }

    /** @param array<mixed> $job */
    private function offre(array $job): ?OffreBrute
    {
        $id = ReponseJson::texte($job['id'] ?? null);
        $titre = ReponseJson::texte($job['jobTitle'] ?? null);
        if (null === $id || null === $titre) {
            return null;
        }
        $min = TexteSalaire::entier($job['annualSalaryMin'] ?? null);
        $max = TexteSalaire::entier($job['annualSalaryMax'] ?? null);

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: $id,
            intitule: $titre,
            entreprise: ReponseJson::texte($job['companyName'] ?? null),
            remote: true,
            contrat: $this->contrat($job['jobType'] ?? null),
            publieeLe: ReponseJson::date($job['pubDate'] ?? null),
            salaireTexte: TexteSalaire::annuel($min, $max, ReponseJson::texte($job['salaryCurrency'] ?? null)),
            salaireMin: $min,
            salaireMax: $max,
            url: ReponseJson::url($job['url'] ?? null),
            description: ReponseJson::texte($job['jobExcerpt'] ?? null),
            texteComplet: ReponseJson::texteLong($job['jobDescription'] ?? null),
            salaireDevise: TexteSalaire::devise($job['salaryCurrency'] ?? null),
        );
    }

    /** Le type de contrat arrive en liste (« ["Full-Time"] ») ou en texte : on garde le premier connu. */
    private function contrat(mixed $types): ?string
    {
        foreach (is_array($types) ? $types : [$types] as $type) {
            $libelle = self::TYPES[mb_strtolower((string) ReponseJson::texte($type))] ?? null;
            if (null !== $libelle) {
                return $libelle;
            }
        }

        return null;
    }
}
