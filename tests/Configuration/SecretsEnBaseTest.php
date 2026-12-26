<?php

declare(strict_types=1);

namespace App\Tests\Configuration;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\EtatSecret;
use App\Configuration\ErreurSecret;
use App\Configuration\GenererCleCommande;
use App\Configuration\ReChiffreurSecrets;
use App\Configuration\RotationCleCommande;
use App\Configuration\TableSecrets;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

/** Secrets chiffrés en base : lecture SQL brute, nonce par valeur, clé absente, rotation et chiffrement des valeurs en clair. */
final class SecretsEnBaseTest extends BaseDeDonneesTestCase
{
    private const CLE_API = 'cle-api-fictive-reconnaissable-42';
    private const JETON = 'jeton-fictif-reconnaissable-77';

    private function coffre(string $cle = Montage::CLE_FICTIVE): CoffreSecrets
    {
        return new CoffreSecrets([], new TableSecrets($this->em), new MockClock('2026-12-24 10:00:00'), new ChiffreurSecrets($cle));
    }

    private function rechiffreur(): ReChiffreurSecrets
    {
        return new ReChiffreurSecrets($this->em->getConnection());
    }

    /** @return array<string, string> */
    private function lignesBrutes(): array
    {
        return $this->em->getConnection()->fetchAllKeyValue('SELECT nom, valeur FROM secret_enregistre ORDER BY nom');
    }

    private function insererEnClair(string $nom, string $valeur): void
    {
        $this->em->getConnection()->insert('secret_enregistre', ['nom' => $nom, 'valeur' => $valeur, 'mis_a_jour_le' => '2026-12-24 10:00:00']);
    }

    private function commande(string $actuelle, string $nouvelle): CommandTester
    {
        return new CommandTester(new RotationCleCommande($this->rechiffreur(), $actuelle, $nouvelle));
    }

    public function testUnSecretEnregistreEstIllisibleEnBaseEtSeRelitCorrectement(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);

        $brut = $this->lignesBrutes();
        self::assertStringStartsWith('v1:', $brut[CoffreSecrets::ADZUNA_APP_KEY]);
        self::assertStringNotContainsString(self::CLE_API, $brut[CoffreSecrets::ADZUNA_APP_KEY]);
        $this->em->clear();
        self::assertSame(self::CLE_API, $this->coffre()->lire(CoffreSecrets::ADZUNA_APP_KEY));
    }

    public function testDeuxEnregistrementsDeLaMemeValeurDonnentDeuxChiffresDifferents(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::MISTRAL_API_KEY, self::CLE_API);
        $premier = $this->lignesBrutes()[CoffreSecrets::MISTRAL_API_KEY];
        $this->coffre()->enregistrer(CoffreSecrets::MISTRAL_API_KEY, self::CLE_API);

        self::assertNotSame($premier, $this->lignesBrutes()[CoffreSecrets::MISTRAL_API_KEY]);
    }

    public function testSansCleEnregistrerRefuseAvecLeMessageEtRienNEstEcrit(): void
    {
        try {
            $this->coffre('')->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
            self::fail('Sans clé maîtresse, l\'enregistrement doit être refusé.');
        } catch (ErreurSecret $e) {
            self::assertStringContainsString('php bin/console app:secrets:generer-cle', $e->getMessage());
            self::assertStringContainsString('.env.local', $e->getMessage());
        }
        self::assertSame([], $this->lignesBrutes());
    }

    public function testLireUnSecretChiffreSansCleOuAvecUneMauvaiseCleNeLevePasDErreur(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);

        foreach (['', Montage::AUTRE_CLE_FICTIVE, 'pas-une-cle'] as $cle) {
            $coffre = $this->coffre($cle);
            self::assertNull($coffre->lire(CoffreSecrets::ADZUNA_APP_KEY));
            self::assertSame(EtatSecret::Absente, $coffre->etat(CoffreSecrets::ADZUNA_APP_KEY));
            self::assertSame('texte', $coffre->masquer('texte'));
        }
    }

    public function testUneValeurRecopieeSousUnAutreNomNEstPasLue(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
        $this->insererEnClair(CoffreSecrets::MISTRAL_API_KEY, $this->lignesBrutes()[CoffreSecrets::ADZUNA_APP_KEY]);

        self::assertNull($this->coffre()->lire(CoffreSecrets::MISTRAL_API_KEY));
    }

    public function testLaRotationRechiffreToutAvecLaNouvelleCle(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
        $this->coffre()->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, self::JETON);
        $avant = $this->lignesBrutes();

        $commande = $this->commande(Montage::CLE_FICTIVE, Montage::AUTRE_CLE_FICTIVE);
        $commande->execute([]);

        self::assertSame(0, $commande->getStatusCode());
        self::assertStringContainsString('2 secret(s)', $commande->getDisplay());
        self::assertStringNotContainsString(Montage::AUTRE_CLE_FICTIVE, $commande->getDisplay());
        self::assertNotSame($avant, $this->lignesBrutes());
        $this->em->clear();
        self::assertSame(self::CLE_API, $this->coffre(Montage::AUTRE_CLE_FICTIVE)->lire(CoffreSecrets::ADZUNA_APP_KEY));
        self::assertSame(self::JETON, $this->coffre(Montage::AUTRE_CLE_FICTIVE)->lire(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN));
        self::assertNull($this->coffre(Montage::CLE_FICTIVE)->lire(CoffreSecrets::ADZUNA_APP_KEY), 'l\'ancienne clé ne relit plus rien');
    }

    public function testUneRotationEnEchecNeModifieRien(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
        $this->insererEnClair(CoffreSecrets::MISTRAL_API_KEY, 'valeur-en-clair-qui-bloque');
        $avant = $this->lignesBrutes();

        $commande = $this->commande(Montage::CLE_FICTIVE, Montage::AUTRE_CLE_FICTIVE);
        $commande->execute([]);

        self::assertSame(1, $commande->getStatusCode());
        self::assertStringContainsString('Aucune valeur n\'a été modifiée', $commande->getDisplay());
        self::assertStringNotContainsString('valeur-en-clair-qui-bloque', $commande->getDisplay());
        self::assertSame($avant, $this->lignesBrutes());
    }

    public function testLaRotationExigeUneNouvelleCleDifferente(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
        $avant = $this->lignesBrutes();

        foreach (['', Montage::CLE_FICTIVE] as $nouvelle) {
            $commande = $this->commande(Montage::CLE_FICTIVE, $nouvelle);
            $commande->execute([]);
            self::assertSame(1, $commande->getStatusCode());
        }
        self::assertSame($avant, $this->lignesBrutes());
    }

    public function testLaMigrationChiffreLesValeursEnClairEtLaisseLesAutres(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::MISTRAL_API_KEY, self::JETON);
        $dejaChiffre = $this->lignesBrutes()[CoffreSecrets::MISTRAL_API_KEY];
        $this->insererEnClair(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);

        $nombre = $this->rechiffreur()->chiffrerLesValeursEnClair(new ChiffreurSecrets(Montage::CLE_FICTIVE));

        self::assertSame(1, $nombre);
        $brut = $this->lignesBrutes();
        self::assertStringStartsWith('v1:', $brut[CoffreSecrets::ADZUNA_APP_KEY]);
        self::assertStringNotContainsString(self::CLE_API, $brut[CoffreSecrets::ADZUNA_APP_KEY]);
        self::assertSame($dejaChiffre, $brut[CoffreSecrets::MISTRAL_API_KEY]);
        $this->em->clear();
        self::assertSame(self::CLE_API, $this->coffre()->lire(CoffreSecrets::ADZUNA_APP_KEY));
    }

    public function testLaMigrationSansCleEchoueSiDesValeursSontEnClairEtPasseSinon(): void
    {
        self::assertSame(0, $this->rechiffreur()->chiffrerLesValeursEnClair(new ChiffreurSecrets('')), 'rien à chiffrer : aucune clé exigée');

        $this->insererEnClair(CoffreSecrets::ADZUNA_APP_KEY, self::CLE_API);
        try {
            $this->rechiffreur()->chiffrerLesValeursEnClair(new ChiffreurSecrets(''));
            self::fail('Une valeur en clair sans clé maîtresse doit faire échouer la migration.');
        } catch (ErreurSecret $e) {
            self::assertStringContainsString('app:secrets:generer-cle', $e->getMessage());
        }
        self::assertSame(self::CLE_API, $this->lignesBrutes()[CoffreSecrets::ADZUNA_APP_KEY], 'la valeur n\'est pas touchée');
    }

    public function testLaCommandeGenererCleAfficheUneCleValideSansEcrireDeFichier(): void
    {
        $commande = new CommandTester(new GenererCleCommande());
        $commande->execute([]);

        self::assertSame(0, $commande->getStatusCode());
        self::assertSame(1, preg_match('/APP_CLE_SECRETS=(\S+)/', $commande->getDisplay(), $m));
        self::assertSame(ChiffreurSecrets::LONGUEUR_CLE, strlen((string) base64_decode($m[1], true)));
        self::assertStringContainsString('SAUVEGARDEZ', $commande->getDisplay());
    }
}
