<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Ia\ReglagesIa;
use App\Profil\Profil;
use App\Profil\StockProfil;
use App\Reglages\Reglages;
use App\Reglages\StockReglages;

/** Assemblages de test : réglages et profil en mémoire, sans base de données. */
final class Montage
{
    public static function stockReglages(?string $actif = null, array $parametres = []): StockReglages
    {
        $reglages = new Reglages();
        $reglages->setFournisseurActif($actif);
        $reglages->setParametresIa($parametres);

        return new class($reglages) extends StockReglages {
            public function __construct(private readonly Reglages $reglages)
            {
            }

            public function charger(): Reglages
            {
                return $this->reglages;
            }

            public function enregistrer(): void
            {
            }
        };
    }

    public static function stockProfil(?Profil $profil = null): StockProfil
    {
        return new class($profil ?? new Profil()) extends StockProfil {
            public int $enregistrements = 0;

            public function __construct(private readonly Profil $profil)
            {
            }

            public function charger(): Profil
            {
                return $this->profil;
            }

            public function enregistrer(): void
            {
                ++$this->enregistrements;
            }
        };
    }

    public static function registre(FournisseurIa $fournisseur): RegistreFournisseurs
    {
        return new RegistreFournisseurs([$fournisseur], new ReglagesIa(self::stockReglages($fournisseur->identifiant())));
    }
}
