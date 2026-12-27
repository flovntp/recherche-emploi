<?php

declare(strict_types=1);

namespace App\FranceTravail;

use App\Configuration\CoffreSecrets;
use App\Evenement\FranceTravailEvenements;
use App\Ia\ResultatTest;
use App\Offre\ErreurSource;
use App\Offre\Source\FranceTravailOffres;

/**
 * Bouton « Tester » de France Travail : une même application peut avoir les événements sans les offres
 * (accès restreint aux particuliers) ou l'inverse. Un droit non accordé n'est pas un échec tant que l'autre répond.
 */
class TestFranceTravail
{
    public function __construct(
        private readonly FranceTravailEvenements $evenements,
        private readonly FranceTravailOffres $offres,
        private readonly CoffreSecrets $coffre,
    ) {
    }

    public function tester(): ResultatTest
    {
        $evenements = $this->essayer($this->evenements->verifierDroit(...));
        $offres = $this->essayer($this->offres->verifierDroit(...));

        if (null === $evenements && null === $offres) {
            return new ResultatTest(true, 'France Travail répond correctement (offres et événements).');
        }
        if (null === $evenements && $offres instanceof DroitNonAccorde) {
            return new ResultatTest(true, 'France Travail répond pour les événements. Les offres d\'emploi ne sont pas accordées à votre application (accès restreint) : Adzuna s\'en charge.');
        }
        if (null === $offres && $evenements instanceof DroitNonAccorde) {
            return new ResultatTest(true, 'France Travail répond pour les offres d\'emploi. Les événements ne sont pas accordés à votre application : abonnez-la à « Mes évènements emploi » sur francetravail.io pour les voir.');
        }

        $messages = array_unique(array_map(static fn (ErreurSource $e): string => $e->getMessage(), array_filter([$evenements, $offres])));

        return new ResultatTest(false, $this->coffre->masquer(implode(' ', $messages)));
    }

    private function essayer(callable $verification): ?ErreurSource
    {
        try {
            $verification();
        } catch (ErreurSource $e) {
            return $e;
        }

        return null;
    }
}
