<?php

declare(strict_types=1);

namespace App\Devise;

use App\Offre\Offre;
use App\Offre\SalaireAnnuel;

/**
 * Classe des offres du salaire le plus haut au plus bas, à l'année et en euros : par le haut de la fourchette, puis par son
 * bas. Les offres sans montant lisible ou sans taux de change vont à la fin. À égalité, l'ordre reçu est gardé.
 */
final class TriSalaire
{
    public function __construct(private readonly ConvertisseurEuros $convertisseur)
    {
    }

    /**
     * @param list<Offre> $offres
     *
     * @return list<Offre>
     */
    public function trier(array $offres): array
    {
        // Chaque salaire n'est lu et converti qu'une fois, avant la comparaison.
        $lignes = array_map(fn (Offre $offre): array => [$offre, $this->bornes($offre)], $offres);
        // usort garde l'ordre reçu à égalité ; une offre sans bornes (null) passe après toutes les autres.
        usort($lignes, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return array_column($lignes, 0);
    }

    /** @return array{int, int}|null [haut, bas] de la fourchette en euros par an */
    private function bornes(Offre $offre): ?array
    {
        $salaire = SalaireAnnuel::de($offre);
        $haut = $salaire->max ?? $salaire->min;
        $bas = $salaire->min ?? $salaire->max;
        if (null === $haut || null === $bas) {
            return null;
        }
        $haut = $this->convertisseur->enEuros($haut, $salaire->devise);
        $bas = $this->convertisseur->enEuros($bas, $salaire->devise);

        return null === $haut || null === $bas ? null : [$haut, $bas];
    }
}
