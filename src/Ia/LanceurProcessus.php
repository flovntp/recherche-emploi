<?php

declare(strict_types=1);

namespace App\Ia;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/** Lance un programme externe (tableau d'arguments, entrée par stdin, délai maximal). Remplaçable dans les tests. */
#[AsAlias(LanceurSymfonyProcess::class)]
interface LanceurProcessus
{
    /** Chemin complet du programme, ou null s'il est introuvable. */
    public function resoudre(string $binaire): ?string;

    /**
     * @param list<string>          $commande commande[0] = programme
     * @param array<string, string> $env      variables ajoutées à l'environnement
     * @param bool                  $isole    seules passent les variables permises (et $env), dans un dossier vide ;
     *                                        sinon, environnement et dossier de l'appli
     *
     * @throws ErreurFournisseur programme introuvable ou délai dépassé
     */
    public function lancer(string $nom, array $commande, string $entree, int $delai, array $env = [], bool $isole = true): SortieCommande;
}
