<?php

declare(strict_types=1);

namespace App\FranceTravail;

use App\Configuration\CoffreSecrets;
use App\Offre\ErreurSource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Jeton OAuth2 (client credentials) de France Travail, mis en cache jusqu'à son expiration, un par liste de scopes. */
class JetonFranceTravail
{
    private const MARGE_EXPIRATION = 60;
    private const DUREE_DEFAUT = 1500;
    private const DUREE_REFUS = 86400;
    /** Motifs OAuth2 qui signifient « identifiants valides, mais droit non accordé ». */
    private const MOTIFS_DROIT = ['invalid_scope', 'access_denied'];

    public function __construct(
        #[Autowire(service: 'france_travail.client')] private readonly HttpClientInterface $client,
        private readonly CacheInterface $cache,
        private readonly CoffreSecrets $coffre,
        #[Autowire('%env(FRANCE_TRAVAIL_TOKEN_URL)%')] private readonly string $urlJeton,
    ) {
    }

    public function estConfigure(): bool
    {
        return null !== $this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID) && null !== $this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET);
    }

    /**
     * @param string $api nom de l'API visée, cité dans le message si France Travail refuse le droit
     *
     * @throws DroitNonAccorde le scope n'est pas accordé à l'application (identifiants valides)
     * @throws ErreurSource    identifiants absents, refusés ou service injoignable
     */
    public function jeton(string $scopes, string $api = 'cette API'): string
    {
        if (!$this->estConfigure()) {
            throw new ErreurSource('France Travail : source non configurée (FRANCE_TRAVAIL_CLIENT_ID et FRANCE_TRAVAIL_CLIENT_SECRET manquent).');
        }

        return $this->cache->get($this->cle('france_travail_jeton_', $scopes), function (ItemInterface $item) use ($scopes, $api): string {
            [$jeton, $duree] = $this->demander($scopes, $api);
            $item->expiresAfter(max(1, $duree - self::MARGE_EXPIRATION));

            return $jeton;
        });
    }

    /** Mémorise 24 h que ce scope est refusé pour l'identifiant client courant (un autre identifiant l'efface). */
    public function memoriserRefus(string $scopes): void
    {
        $this->cache->delete($this->cle('france_travail_refus_', $scopes));
        $this->cache->get($this->cle('france_travail_refus_', $scopes), function (ItemInterface $item): bool {
            $item->expiresAfter(self::DUREE_REFUS);

            return true;
        });
    }

    public function oublierRefus(string $scopes): void
    {
        $this->cache->delete($this->cle('france_travail_refus_', $scopes));
    }

    public function refusMemorise(string $scopes): bool
    {
        if (!$this->estConfigure()) {
            return false;
        }

        // Absent : on range « faux » une seconde seulement (memoriserRefus() remplace toujours la valeur).
        return $this->cache->get($this->cle('france_travail_refus_', $scopes), static function (ItemInterface $item): bool {
            $item->expiresAfter(1);

            return false;
        });
    }

    private function cle(string $prefixe, string $scopes): string
    {
        return $prefixe.sha1($scopes.'|'.$this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID));
    }

    /** @return array{0: string, 1: int} */
    private function demander(string $scopes, string $api): array
    {
        try {
            $reponse = $this->client->request('POST', $this->urlJeton, ['body' => [
                'grant_type' => 'client_credentials',
                'client_id' => $this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID),
                'client_secret' => $this->coffre->lire(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET),
                'scope' => $scopes,
            ]]);
            $donnees = $reponse->toArray();
        } catch (ExceptionInterface $e) {
            if (in_array($this->corpsRefus($e)['error'] ?? null, self::MOTIFS_DROIT, true)) {
                throw new DroitNonAccorde(sprintf('France Travail n\'a pas accordé l\'accès à %s à votre application.', $api), 0, $e);
            }
            throw new ErreurSource('France Travail : jeton refusé ou service injoignable ('.$this->coffre->masquer($e->getMessage().$this->motifRefus($e)).'). Vérifiez les identifiants et les scopes ('.$scopes.').', 0, $e);
        }
        $jeton = $donnees['access_token'] ?? null;
        if (!is_string($jeton) || '' === $jeton) {
            throw new ErreurSource('France Travail : réponse du service de jeton inattendue.');
        }

        return [$jeton, (int) ($donnees['expires_in'] ?? self::DUREE_DEFAUT)];
    }

    /** Le motif OAuth2 renvoyé par France Travail (invalid_scope, invalid_client…), vide s'il n'y en a pas. */
    private function motifRefus(ExceptionInterface $e): string
    {
        $corps = $this->corpsRefus($e);
        $motif = trim(($corps['error'] ?? '').' '.($corps['error_description'] ?? ''));

        return '' === $motif ? '' : ' Motif : '.$motif;
    }

    /** @return array<mixed> le corps JSON de la réponse d'erreur, vide s'il n'y en a pas */
    private function corpsRefus(ExceptionInterface $e): array
    {
        if (!$e instanceof HttpExceptionInterface) {
            return [];
        }
        try {
            $corps = json_decode($e->getResponse()->getContent(false), true);
        } catch (ExceptionInterface) {
            return [];
        }

        return is_array($corps) ? $corps : [];
    }
}
