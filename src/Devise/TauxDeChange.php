<?php

declare(strict_types=1);

namespace App\Devise;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Taux de référence de la Banque centrale européenne (XML public, sans clé, base euro : 1 EUR = « rate » unités de la devise),
 * gardés 24 h en cache. La BCE ne publie rien le week-end ni les jours fériés : le dernier fichier publié convient.
 * Si elle ne répond pas, les derniers taux connus servent, et elle n'est pas rappelée avant quelques minutes.
 */
#[AsAlias(ConvertisseurEuros::class)]
final class TauxDeChange implements ConvertisseurEuros, ResetInterface
{
    private const CHEMIN = '/stats/eurofxref/eurofxref-daily.xml';
    public const CLE_FRAIS = 'devise.taux';
    private const CLE_SECOURS = 'devise.taux.secours';
    private const CLE_ECHEC = 'devise.taux.echec';
    private const DUREE_FRAIS = 86400;
    private const DUREE_SECOURS = 2592000;
    private const DUREE_ECHEC = 600;

    /** @var array<string, float>|null taux lus pendant la requête ou le message en cours */
    private ?array $taux = null;

    public function __construct(
        #[Autowire(service: 'ecb.client')] private readonly HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $journal,
    ) {
    }

    public function enEuros(int $montant, ?string $devise): ?int
    {
        if (null === $devise || self::EURO === $devise) {
            return $montant;
        }
        $taux = ($this->taux ??= $this->charger())[$devise] ?? null;

        return null === $taux ? null : (int) round($montant / $taux);
    }

    /** Un processus long (messenger) relit le cache à chaque message. */
    public function reset(): void
    {
        $this->taux = null;
    }

    /** @return array<string, float> vide si aucun taux n'a pu être lu et qu'aucun n'est gardé */
    private function charger(): array
    {
        $frais = $this->cache->getItem(self::CLE_FRAIS);
        if ($frais->isHit()) {
            return $frais->get();
        }
        $secours = $this->cache->getItem(self::CLE_SECOURS);
        $echec = $this->cache->getItem(self::CLE_ECHEC);
        $taux = $echec->isHit() ? [] : $this->telecharger();
        if ([] === $taux) {
            if (!$echec->isHit()) {
                $this->cache->save($echec->set(true)->expiresAfter(self::DUREE_ECHEC));
            }

            return $secours->isHit() ? $secours->get() : [];
        }
        $this->cache->save($frais->set($taux)->expiresAfter(self::DUREE_FRAIS));
        $this->cache->save($secours->set($taux)->expiresAfter(self::DUREE_SECOURS));

        return $taux;
    }

    /** @return array<string, float> vide en cas d'échec (journalisé) */
    private function telecharger(): array
    {
        try {
            $taux = $this->lire($this->client->request('GET', self::CHEMIN)->getContent());
        } catch (ExceptionInterface $e) {
            $this->journal->warning('Taux de change : la BCE ne répond pas.', ['exception' => $e]);

            return [];
        }
        if ([] === $taux) {
            $this->journal->warning('Taux de change : réponse de la BCE illisible.');
        }

        return $taux;
    }

    /**
     * Lecture sans réseau ni entités : un document qui déclare un DOCTYPE est refusé.
     *
     * @return array<string, float>
     */
    private function lire(string $xml): array
    {
        if ('' === trim($xml) || false !== stripos($xml, '<!DOCTYPE')) {
            return [];
        }
        $document = new \DOMDocument();
        $avant = libxml_use_internal_errors(true);
        $lu = $document->loadXML($xml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($avant);
        if (!$lu) {
            return [];
        }
        $taux = [];
        foreach ($document->getElementsByTagName('Cube') as $cube) {
            $devise = $cube->getAttribute('currency');
            $valeur = (float) $cube->getAttribute('rate');
            if (1 === preg_match('/^[A-Z]{3}$/', $devise) && $valeur > 0) {
                $taux[$devise] = $valeur;
            }
        }

        return $taux;
    }
}
