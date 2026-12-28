<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\OffreBrute;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Offres en télétravail de Remotive (API publique sans clé). Source tierce : un seul appel pour toute
 * l'exécution et au plus un toutes les 6 h (liste complète gardée en cache, filtrée localement par intitulé).
 * Mention obligatoire : citer Remotive (bouton « Voir l'annonce (Remotive) ») et renvoyer vers l'annonce sur Remotive.
 */
final class Remotive extends SourceTeletravail
{
    public const IDENTIFIANT = 'remotive';

    private const CLE_CACHE = 'remotive.offres';
    private const DUREE_CACHE = 21600;
    private const TYPES = [
        'full_time' => 'Temps plein',
        'part_time' => 'Temps partiel',
        'freelance' => 'Freelance',
        'contract' => 'Contrat',
    ];

    public function __construct(
        #[Autowire(service: 'remotive.client')] private readonly HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] CacheItemPoolInterface $cache,
        #[Autowire('%env(bool:REMOTIVE_ENABLED)%')] bool $active,
    ) {
        parent::__construct($cache, $active);
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Remotive';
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
        $donnees = ReponseJson::lire($this->client->request('GET', '/api/remote-jobs'), $this->nom());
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
        $titre = ReponseJson::texte($job['title'] ?? null);
        if (null === $id || null === $titre) {
            return null;
        }

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: $id,
            intitule: $titre,
            entreprise: ReponseJson::texte($job['company_name'] ?? null),
            remote: true,
            contrat: self::TYPES[(string) ($job['job_type'] ?? '')] ?? null,
            publieeLe: ReponseJson::date($job['publication_date'] ?? null),
            salaireTexte: ReponseJson::texte($job['salary'] ?? null),
            url: ReponseJson::url($job['url'] ?? null),
            description: ReponseJson::texte($job['description'] ?? null),
            texteComplet: ReponseJson::texteLong($job['description'] ?? null),
        );
    }
}
