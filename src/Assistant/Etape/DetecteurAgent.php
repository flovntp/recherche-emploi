<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurCli;
use App\Ia\FournisseurIa;
use App\Ia\LanceurProcessus;

/** Détecte la CLI d'un agent d'IA : programme trouvé et version affichée par `--version`. */
class DetecteurAgent
{
    private const DELAI_VERSION_SECONDES = 10;
    private const LONGUEUR_VERSION_MAX = 60;

    public function __construct(private readonly LanceurProcessus $lanceur)
    {
    }

    /** Chemin ou nom du programme attendu (réglage ou valeur par défaut) ; null pour un fournisseur qui n'est pas une CLI. */
    public function attendu(FournisseurIa $fournisseur): ?string
    {
        return $fournisseur instanceof FournisseurCli ? $fournisseur->binaire() : null;
    }

    /** Première ligne de `--version`, ou null si le programme est introuvable ou ne répond pas. */
    public function version(FournisseurIa $fournisseur): ?string
    {
        if (!$fournisseur instanceof FournisseurCli || !$fournisseur->disponible()) {
            return null;
        }
        try {
            $sortie = $this->lanceur->lancer($fournisseur->nom(), [$fournisseur->binaire(), '--version'], '', self::DELAI_VERSION_SECONDES);
        } catch (ErreurFournisseur) {
            return null;
        }
        $ligne = trim(strtok(trim($sortie->sortie), "\n") ?: '');

        return $sortie->reussie() && '' !== $ligne ? mb_substr($ligne, 0, self::LONGUEUR_VERSION_MAX) : null;
    }
}
