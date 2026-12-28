<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Empreinte;
use App\Offre\Offre;

/**
 * Recherche modifiée : les offres trouvées avec les anciens critères sortent de ses résultats. Le lien ne dit pas quel
 * intitulé a trouvé l'offre : restent celles du passage qui vient d'avoir lieu, et celles qui répondent aux critères actuels.
 */
final class MenageResultats
{
    public function __construct(private readonly RechercheOffreRepository $liens)
    {
    }

    /**
     * Rien n'est retiré si la modification n'enlève aucun critère (titre, salaire, seuil, intitulé ajouté…).
     *
     * @param Recherche   $avant    copie prise avant la modification
     * @param list<Offre> $trouvees les offres que la recherche modifiée vient de trouver (aucune si elle est en pause)
     *
     * @return int le nombre d'offres retirées
     */
    public function apresModification(Recherche $avant, Recherche $apres, array $trouvees): int
    {
        if (null === $avant->getId() || !$this->critereRetire($avant, $apres)) {
            return 0;
        }
        $gardees = array_flip(array_map(static fn (Offre $o): int => (int) $o->getId(), $trouvees));
        $lieuChange = $this->lieuChange($avant, $apres);
        $perimees = array_values(array_filter(
            $this->liens->offresDe($apres),
            fn (Offre $o): bool => !isset($gardees[(int) $o->getId()]) && ($lieuChange || !$this->intituleCorrespond($apres, $o)),
        ));
        $this->liens->oublier($apres, $perimees);

        return count($perimees);
    }

    private function critereRetire(Recherche $avant, Recherche $apres): bool
    {
        return $this->lieuChange($avant, $apres) || [] !== array_diff($this->normalises($avant), $this->normalises($apres));
    }

    private function lieuChange(Recherche $avant, Recherche $apres): bool
    {
        if ($avant->isRemote() || $apres->isRemote()) {
            return $avant->isRemote() !== $apres->isRemote();
        }

        return $avant->getVille() !== $apres->getVille() || $avant->getRayonKm() !== $apres->getRayonKm();
    }

    private function intituleCorrespond(Recherche $recherche, Offre $offre): bool
    {
        foreach ($recherche->getIntitules() as $intitule) {
            if (Empreinte::intituleCorrespond($intitule, $offre->getIntitule())) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function normalises(Recherche $recherche): array
    {
        return array_map(Empreinte::normaliser(...), $recherche->getIntitules());
    }
}
