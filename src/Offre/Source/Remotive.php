<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\Empreinte;
use App\Offre\ErreurSource;
use App\Offre\ChercheLesOffres;
use App\Offre\OffreBrute;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Offres en télétravail de Remotive (API publique sans clé). Source tierce : un seul appel pour toute
 * l'exécution et au plus un toutes les 6 h (liste complète gardée en cache, filtrée localement par intitulé).
 * Mention obligatoire : afficher « via Remotive » et renvoyer vers l'annonce sur Remotive.
 */
final class Remotive implements SourceOffres
{
    use ChercheLesOffres;

    public const IDENTIFIANT = 'remotive';

    private const CLE_CACHE = 'remotive.offres';
    private const DUREE_CACHE = 21600;
    private const TYPES = [
        'full_time' => 'Temps plein',
        'part_time' => 'Temps partiel',
        'freelance' => 'Freelance',
        'contract' => 'Contrat',
    ];

    /** Erreur de l'appel déjà fait dans ce processus : pas de nouvel appel pour les autres recherches. */
    private ?ErreurSource $erreur = null;

    public function __construct(
        #[Autowire(service: 'remotive.client')] private readonly HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(bool:REMOTIVE_ENABLED)%')] private readonly bool $active,
    ) {
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Remotive';
    }

    public function estConfiguree(): bool
    {
        return $this->active;
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return $this->active && $critere->remote;
    }

    /** Remotive renvoie toujours sa liste entière : le résultat est complet. */
    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        if (!$this->accepte($critere)) {
            return new ResultatSource([]);
        }
        $mots = explode(' ', Empreinte::normaliser($critere->intitule));

        return new ResultatSource(array_values(array_filter(
            $this->offres(),
            static function (OffreBrute $offre) use ($mots): bool {
                $titre = Empreinte::normaliser($offre->intitule);
                foreach ($mots as $mot) {
                    if (!str_contains($titre, $mot)) {
                        return false;
                    }
                }

                return true;
            },
        )));
    }

    /** @return list<OffreBrute> toute la liste, depuis le cache de moins de 6 h ou par un appel unique */
    private function offres(): array
    {
        if (null !== $this->erreur) {
            throw $this->erreur;
        }
        $item = $this->cache->getItem(self::CLE_CACHE);
        if ($item->isHit() && is_array($item->get())) {
            return $item->get();
        }
        try {
            $offres = $this->telecharger();
        } catch (ErreurSource $e) {
            $this->erreur = $e;
            throw $e;
        }
        $this->cache->save($item->set($offres)->expiresAfter(self::DUREE_CACHE));

        return $offres;
    }

    /** @return list<OffreBrute> */
    private function telecharger(): array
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
        );
    }
}
