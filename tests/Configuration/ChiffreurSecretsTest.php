<?php

declare(strict_types=1);

namespace App\Tests\Configuration;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\ErreurSecret;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;

/** Chiffrement libsodium des secrets : clés et valeurs fictives uniquement. */
final class ChiffreurSecretsTest extends TestCase
{
    private const VALEUR = 'valeur-secrete-fictive-123';

    private function chiffreur(string $cle = Montage::CLE_FICTIVE): ChiffreurSecrets
    {
        return new ChiffreurSecrets($cle);
    }

    public function testUneValeurChiffreeSeRelitEtNeContientPasLeClair(): void
    {
        $stocke = $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR);

        self::assertStringStartsWith('v1:', $stocke);
        self::assertStringNotContainsString(self::VALEUR, $stocke);
        self::assertSame(self::VALEUR, $this->chiffreur()->dechiffrer('ADZUNA_APP_KEY', $stocke));
    }

    public function testDeuxChiffrementsDeLaMemeValeurDifferent(): void
    {
        self::assertNotSame(
            $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR),
            $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR),
        );
    }

    public function testUneValeurAltereeEstRefusee(): void
    {
        $stocke = $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR);
        $brut = (string) base64_decode(substr($stocke, 3), true);
        $brut[strlen($brut) - 1] = $brut[strlen($brut) - 1] ^ "\x01";

        $this->expectException(ErreurSecret::class);
        $this->chiffreur()->dechiffrer('ADZUNA_APP_KEY', 'v1:'.base64_encode($brut));
    }

    public function testUneValeurRecopieeSousUnAutreNomEstRefusee(): void
    {
        $stocke = $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR);

        $this->expectException(ErreurSecret::class);
        $this->chiffreur()->dechiffrer('MISTRAL_API_KEY', $stocke);
    }

    public function testUneValeurSansPrefixeEstRefusee(): void
    {
        $this->expectException(ErreurSecret::class);
        $this->chiffreur()->dechiffrer('ADZUNA_APP_KEY', self::VALEUR);
    }

    public function testUneMauvaiseCleEstRefusee(): void
    {
        $stocke = $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR);

        $this->expectException(ErreurSecret::class);
        $this->chiffreur(Montage::AUTRE_CLE_FICTIVE)->dechiffrer('ADZUNA_APP_KEY', $stocke);
    }

    public function testUneValeurTronqueeEstRefusee(): void
    {
        $this->expectException(ErreurSecret::class);
        $this->chiffreur()->dechiffrer('ADZUNA_APP_KEY', 'v1:'.base64_encode('court'));
    }

    public function testUneCleAbsenteDemandeDeLaGenerer(): void
    {
        $chiffreur = $this->chiffreur('');
        self::assertFalse($chiffreur->disponible());

        $this->expectException(ErreurSecret::class);
        $this->expectExceptionMessage('app:secrets:generer-cle');
        $chiffreur->chiffrer('ADZUNA_APP_KEY', self::VALEUR);
    }

    public function testUneCleInvalideEstRefuseeSansDevoilerLaValeur(): void
    {
        try {
            $this->chiffreur('pas-une-cle')->chiffrer('ADZUNA_APP_KEY', self::VALEUR);
            self::fail('Une clé invalide doit être refusée.');
        } catch (ErreurSecret $e) {
            self::assertStringNotContainsString('pas-une-cle', $e->getMessage());
            self::assertStringNotContainsString(self::VALEUR, $e->getMessage());
        }
    }

    public function testLeMessageDErreurNeContientNiLaValeurNiLaCle(): void
    {
        try {
            $this->chiffreur(Montage::AUTRE_CLE_FICTIVE)->dechiffrer('ADZUNA_APP_KEY', $this->chiffreur()->chiffrer('ADZUNA_APP_KEY', self::VALEUR));
            self::fail('Une clé fausse doit être refusée.');
        } catch (ErreurSecret $e) {
            self::assertStringNotContainsString(self::VALEUR, $e->getMessage());
            self::assertStringNotContainsString(Montage::AUTRE_CLE_FICTIVE, $e->getMessage());
        }
    }

    public function testUneCleGenereeEstUtilisable(): void
    {
        $cle = ChiffreurSecrets::genererCle();

        self::assertSame(ChiffreurSecrets::LONGUEUR_CLE, strlen((string) base64_decode($cle, true)));
        self::assertSame('x', $this->chiffreur($cle)->dechiffrer('MISTRAL_API_KEY', $this->chiffreur($cle)->chiffrer('MISTRAL_API_KEY', 'x')));
    }
}
