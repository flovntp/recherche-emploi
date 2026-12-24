<?php

declare(strict_types=1);

namespace App\FranceTravail;

use App\Offre\Empreinte;
use App\Offre\ErreurSource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Trouve le code INSEE d'une commune par son nom (API ouverte geo.api.gouv.fr) : France Travail filtre par code commune. */
class GeocodeurCommune
{
    private const DUREE_CACHE = 30 * 86400;

    public function __construct(
        #[Autowire(service: 'geo.client')] private readonly HttpClientInterface $client,
        private readonly CacheInterface $cache,
    ) {
    }

    /** @throws ErreurSource commune introuvable ou service injoignable */
    public function codeInsee(string $ville): string
    {
        $cle = 'commune_insee_'.sha1(Empreinte::normaliser($ville));

        return $this->cache->get($cle, function (ItemInterface $item) use ($ville): string {
            $item->expiresAfter(self::DUREE_CACHE);

            return $this->chercher($ville);
        });
    }

    private function chercher(string $ville): string
    {
        try {
            $communes = $this->client->request('GET', '/communes', ['query' => [
                'nom' => $ville, 'fields' => 'code', 'boost' => 'population', 'limit' => 1,
            ]])->toArray();
        } catch (ExceptionInterface $e) {
            throw new ErreurSource('Recherche de la commune « '.$ville.' » impossible : '.$e->getMessage(), 0, $e);
        }
        $code = $communes[0]['code'] ?? null;
        if (!is_string($code) || '' === $code) {
            throw new ErreurSource('Commune « '.$ville.' » introuvable : vérifiez le nom de la ville.');
        }

        return $code;
    }
}
