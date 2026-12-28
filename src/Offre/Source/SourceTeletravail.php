<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Offre\ChercheLesOffres;
use App\Offre\Empreinte;
use App\Offre\ErreurSource;
use App\Offre\OffreBrute;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Base des sources tierces d'offres en télétravail sans clé (Remotive, Himalayas, Jobicy) : n'accepte que les critères
 * full remote, garde chaque liste téléchargée en cache, la filtre localement par intitulé et mémorise l'erreur de l'appel
 * déjà fait dans le processus (pas de nouvel appel pour les autres recherches). La liste reçue est toujours complète.
 */
abstract class SourceTeletravail implements SourceOffres
{
    use ChercheLesOffres;

    /** À changer quand OffreBrute gagne un champ : les listes gardées avant, sans ce champ, sont alors retéléchargées. */
    private const VERSION_CACHE = 'v3.';

    private ?ErreurSource $erreur = null;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly bool $active,
    ) {
    }

    /** Clé du cache de la liste à télécharger pour ce critère (une seule liste, ou une par mot-clé). */
    abstract protected function cleCache(CritereRecherche $critere): string;

    /** Durée de garde de la liste, en secondes. */
    abstract protected function dureeCache(): int;

    /**
     * @return list<OffreBrute>
     *
     * @throws ErreurSource
     */
    abstract protected function telecharger(CritereRecherche $critere): array;

    public function estConfiguree(): bool
    {
        return $this->active;
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return $this->active && $critere->remote;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        if (!$this->accepte($critere)) {
            return new ResultatSource([]);
        }

        return new ResultatSource(array_values(array_filter(
            $this->offres($critere),
            static fn (OffreBrute $offre): bool => Empreinte::intituleCorrespond($critere->intitule, $offre->intitule),
        )));
    }

    /** @return list<OffreBrute> depuis le cache, ou par un appel unique */
    private function offres(CritereRecherche $critere): array
    {
        if (null !== $this->erreur) {
            throw $this->erreur;
        }
        $item = $this->cache->getItem(self::VERSION_CACHE.$this->cleCache($critere));
        if ($item->isHit() && is_array($item->get())) {
            return $item->get();
        }
        try {
            $offres = $this->telecharger($critere);
        } catch (ErreurSource $e) {
            $this->erreur = $e;
            throw $e;
        }
        $this->cache->save($item->set($offres)->expiresAfter($this->dureeCache()));

        return $offres;
    }
}
