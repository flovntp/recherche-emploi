<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurCli;
use App\Ia\FournisseurIa;
use App\Ia\LanceurProcessus;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Détecte la CLI d'un agent d'IA : programme trouvé et version affichée par `--version`. */
class DetecteurAgent
{
    private const DELAI_VERSION_SECONDES = 10;
    private const LONGUEUR_VERSION_MAX = 60;
    private const PREFIXE_CACHE = 'version_agent_';
    private const DUREE_CACHE_SECONDES = 86400;
    private const DUREE_SANS_REPONSE_SECONDES = 60;

    public function __construct(private readonly LanceurProcessus $lanceur, private readonly CacheInterface $cache)
    {
    }

    /** Chemin ou nom du programme attendu (réglage ou valeur par défaut) ; null pour un fournisseur qui n'est pas une CLI. */
    public function attendu(FournisseurIa $fournisseur): ?string
    {
        return $fournisseur instanceof FournisseurCli ? $fournisseur->binaire() : null;
    }

    /**
     * Première ligne de `--version`, ou null si le programme est introuvable ou ne répond pas. Gardée en cache pour ne
     * pas lancer le programme à chaque affichage ; la date du fichier dans la clé fait voir une mise à jour aussitôt.
     */
    public function version(FournisseurIa $fournisseur): ?string
    {
        if (!$fournisseur instanceof FournisseurCli || !$fournisseur->disponible()) {
            return null;
        }
        $chemin = (string) $this->lanceur->resoudre($fournisseur->binaire());
        $cle = self::PREFIXE_CACHE.hash('xxh128', $chemin."\0".@filemtime($chemin));

        return $this->cache->get($cle, function (ItemInterface $entree) use ($fournisseur): ?string {
            $version = $this->interroger($fournisseur);
            $entree->expiresAfter(null === $version ? self::DUREE_SANS_REPONSE_SECONDES : self::DUREE_CACHE_SECONDES);

            return $version;
        });
    }

    private function interroger(FournisseurCli $fournisseur): ?string
    {
        try {
            $sortie = $this->lanceur->lancer($fournisseur->nom(), [$fournisseur->binaire(), '--version'], '', self::DELAI_VERSION_SECONDES);
        } catch (ErreurFournisseur) {
            return null;
        }
        $ligne = trim(strtok(trim($sortie->sortie), "\n") ?: '');

        return $sortie->reussie() && '' !== $ligne ? mb_substr($ligne, 0, self::LONGUEUR_VERSION_MAX) : null;
    }
}
