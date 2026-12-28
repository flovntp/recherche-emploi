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

/** Trouve le code INSEE ou le centre d'une commune par son nom (API ouverte geo.api.gouv.fr). */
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
        return $this->cache->get('commune_insee_'.$this->cle($ville), function (ItemInterface $item) use ($ville): string {
            $item->expiresAfter(self::DUREE_CACHE);
            $code = $this->commune($ville, 'code')['code'] ?? null;
            if (!is_string($code) || '' === $code) {
                throw $this->introuvable($ville);
            }

            return $code;
        });
    }

    /**
     * Nom officiel de la commune (« lyon » devient « Lyon »).
     *
     * @throws ErreurSource commune introuvable ou service injoignable
     */
    public function nom(string $ville): string
    {
        return $this->cache->get('commune_nom_'.$this->cle($ville), function (ItemInterface $item) use ($ville): string {
            $item->expiresAfter(self::DUREE_CACHE);
            $nom = $this->commune($ville, 'nom')['nom'] ?? null;
            if (!is_string($nom) || '' === $nom) {
                throw $this->introuvable($ville);
            }

            return $nom;
        });
    }

    /**
     * Centre de la commune en degrés décimaux.
     *
     * @return array{latitude: float, longitude: float}
     *
     * @throws ErreurSource commune introuvable ou service injoignable
     */
    public function centre(string $ville): array
    {
        return $this->cache->get('commune_centre_'.$this->cle($ville), function (ItemInterface $item) use ($ville): array {
            $item->expiresAfter(self::DUREE_CACHE);
            // GeoJSON : [longitude, latitude]
            $point = $this->commune($ville, 'centre')['centre']['coordinates'] ?? null;
            if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
                throw $this->introuvable($ville);
            }

            return ['latitude' => (float) $point[1], 'longitude' => (float) $point[0]];
        });
    }

    private function cle(string $ville): string
    {
        return sha1(Empreinte::normaliser($ville));
    }

    private function introuvable(string $ville): ErreurSource
    {
        return new ErreurSource('Commune « '.$ville.' » introuvable : vérifiez le nom de la ville.');
    }

    /**
     * @return array<mixed> première commune trouvée, vide si aucune
     *
     * @throws ErreurSource
     */
    private function commune(string $ville, string $champs): array
    {
        try {
            $communes = $this->client->request('GET', '/communes', ['query' => [
                'nom' => $ville, 'fields' => $champs, 'boost' => 'population', 'limit' => 1,
            ]])->toArray();
        } catch (ExceptionInterface $e) {
            throw new ErreurSource('Recherche de la commune « '.$ville.' » impossible : '.$e->getMessage(), 0, $e);
        }

        return is_array($communes[0] ?? null) ? $communes[0] : [];
    }
}
