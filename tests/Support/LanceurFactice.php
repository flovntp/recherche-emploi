<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ia\ErreurFournisseur;
use App\Ia\LanceurProcessus;
use App\Ia\SortieCommande;

/** Faux lanceur de processus : n'exécute rien, enregistre les appels et renvoie la sortie préparée. */
final class LanceurFactice implements LanceurProcessus
{
    /** @var list<array{commande: list<string>, entree: string, delai: int, env: array<string, string>, isole: bool}> */
    public array $appels = [];

    /** @param \Closure(list<string>, string): SortieCommande $reponse */
    public function __construct(private readonly \Closure $reponse, private readonly bool $installe = true)
    {
    }

    public static function sortie(string $sortie, int $code = 0, string $erreurs = ''): self
    {
        return new self(static fn (): SortieCommande => new SortieCommande($code, $sortie, $erreurs));
    }

    public function resoudre(string $binaire): ?string
    {
        return $this->installe ? '/usr/bin/'.basename($binaire) : null;
    }

    public function lancer(string $nom, array $commande, string $entree, int $delai, array $env = [], bool $isole = true): SortieCommande
    {
        if (!$this->installe) {
            throw ErreurFournisseur::binaireIntrouvable($commande[0]);
        }
        $this->appels[] = ['commande' => $commande, 'entree' => $entree, 'delai' => $delai, 'env' => $env, 'isole' => $isole];

        return ($this->reponse)($commande, $entree);
    }
}
