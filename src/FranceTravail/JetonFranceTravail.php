<?php

declare(strict_types=1);

namespace App\FranceTravail;

use App\Offre\ErreurSource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Jeton OAuth2 (client credentials) de France Travail, mis en cache jusqu'à son expiration, un par liste de scopes. */
class JetonFranceTravail
{
    private const MARGE_EXPIRATION = 60;
    private const DUREE_DEFAUT = 1500;

    public function __construct(
        #[Autowire(service: 'france_travail.client')] private readonly HttpClientInterface $client,
        private readonly CacheInterface $cache,
        #[Autowire('%env(default::FRANCE_TRAVAIL_CLIENT_ID)%')] private readonly ?string $identifiant,
        #[Autowire('%env(default::FRANCE_TRAVAIL_CLIENT_SECRET)%')] private readonly ?string $secret,
        #[Autowire('%env(FRANCE_TRAVAIL_TOKEN_URL)%')] private readonly string $urlJeton,
    ) {
    }

    public function estConfigure(): bool
    {
        return '' !== trim((string) $this->identifiant) && '' !== trim((string) $this->secret);
    }

    /** @throws ErreurSource identifiants absents, refusés ou service injoignable */
    public function jeton(string $scopes): string
    {
        if (!$this->estConfigure()) {
            throw new ErreurSource('France Travail : source non configurée (FRANCE_TRAVAIL_CLIENT_ID et FRANCE_TRAVAIL_CLIENT_SECRET manquent).');
        }

        return $this->cache->get('france_travail_jeton_'.sha1($scopes), function (ItemInterface $item) use ($scopes): string {
            [$jeton, $duree] = $this->demander($scopes);
            $item->expiresAfter(max(1, $duree - self::MARGE_EXPIRATION));

            return $jeton;
        });
    }

    /** @return array{0: string, 1: int} */
    private function demander(string $scopes): array
    {
        try {
            $reponse = $this->client->request('POST', $this->urlJeton, ['body' => [
                'grant_type' => 'client_credentials',
                'client_id' => $this->identifiant,
                'client_secret' => $this->secret,
                'scope' => $scopes,
            ]]);
            $donnees = $reponse->toArray();
        } catch (ExceptionInterface $e) {
            throw new ErreurSource('France Travail : jeton refusé ou service injoignable ('.$e->getMessage().'). Vérifiez les identifiants et les scopes.', 0, $e);
        }
        $jeton = $donnees['access_token'] ?? null;
        if (!is_string($jeton) || '' === $jeton) {
            throw new ErreurSource('France Travail : réponse du service de jeton inattendue.');
        }

        return [$jeton, (int) ($donnees['expires_in'] ?? self::DUREE_DEFAUT)];
    }
}
