<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\TableSecrets;
use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Ia\ReglagesIa;
use App\Profil\Profil;
use App\Profil\StockProfil;
use App\Reglages\Reglages;
use App\Reglages\StockReglages;
use Symfony\Component\Clock\MockClock;

/** Assemblages de test : réglages et profil en mémoire, sans base de données. */
final class Montage
{
    /** Clé maîtresse FICTIVE (32 octets en base64), la même que dans .env.test. */
    public const CLE_FICTIVE = 'Y2xlLWZpY3RpdmUtZGUtdGVzdC0wMTIzNDU2Nzg5YWI=';
    /** Seconde clé FICTIVE, pour les tests de rotation et de mauvaise clé. */
    public const AUTRE_CLE_FICTIVE = 'YXV0cmUtY2xlLWZpY3RpdmUtdGVzdC05ODc2NTQzMjE=';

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

    /**
     * Coffre de secrets sans base de données : $env imite les variables d'environnement, $base les valeurs saisies dans l'interface.
     *
     * @param array<string, ?string> $env
     * @param array<string, string>  $base
     */
    public static function coffre(array $env = [], array $base = []): CoffreSecrets
    {
        $chiffreur = new ChiffreurSecrets(self::CLE_FICTIVE);
        foreach ($base as $nom => $valeur) {
            $base[$nom] = $chiffreur->chiffrer($nom, $valeur);
        }
        $table = new class($base) extends TableSecrets {
            /** @param array<string, string> $valeurs */
            public function __construct(private array $valeurs)
            {
            }

            public function lire(string $nom): ?string
            {
                return $this->valeurs[$nom] ?? null;
            }

            public function ecrire(string $nom, string $valeur, \DateTimeImmutable $le): void
            {
                $this->valeurs[$nom] = $valeur;
            }

            public function supprimer(string $nom): void
            {
                unset($this->valeurs[$nom]);
            }
        };

        return new CoffreSecrets($env, $table, new MockClock('2026-12-24 10:00:00'), $chiffreur);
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
