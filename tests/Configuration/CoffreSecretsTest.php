<?php

declare(strict_types=1);

namespace App\Tests\Configuration;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\EtatSecret;
use App\Configuration\TableSecrets;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use Symfony\Component\Clock\MockClock;

/** Un seul lecteur de secrets : l'environnement d'abord, la base ensuite ; la valeur ne sort jamais en clair d'un message. */
final class CoffreSecretsTest extends BaseDeDonneesTestCase
{
    /** @param array<string, ?string> $env */
    private function coffre(array $env = []): CoffreSecrets
    {
        return new CoffreSecrets($env, new TableSecrets($this->em), new MockClock('2026-12-24 10:00:00'), new ChiffreurSecrets(Montage::CLE_FICTIVE));
    }

    public function testLaVariableDEnvironnementEstPrioritaireSurLaBase(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, 'cle-saisie-fictive');

        self::assertSame('cle-saisie-fictive', $this->coffre()->lire(CoffreSecrets::ADZUNA_APP_KEY));
        self::assertSame('cle-env-fictive', $this->coffre([CoffreSecrets::ADZUNA_APP_KEY => 'cle-env-fictive'])->lire(CoffreSecrets::ADZUNA_APP_KEY));
    }

    public function testUneVariableVideRetombeSurLaBase(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::MISTRAL_API_KEY, 'cle-saisie-fictive');

        self::assertSame('cle-saisie-fictive', $this->coffre([CoffreSecrets::MISTRAL_API_KEY => ''])->lire(CoffreSecrets::MISTRAL_API_KEY));
        self::assertSame('cle-saisie-fictive', $this->coffre([CoffreSecrets::MISTRAL_API_KEY => '   '])->lire(CoffreSecrets::MISTRAL_API_KEY));
        self::assertSame('cle-saisie-fictive', $this->coffre([CoffreSecrets::MISTRAL_API_KEY => null])->lire(CoffreSecrets::MISTRAL_API_KEY));
    }

    public function testLaValeurSaisieSurvitEtSeRemplace(): void
    {
        $this->coffre()->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, 'premier-jeton');
        $this->coffre()->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, '  second-jeton  ');
        $this->em->clear();

        self::assertSame('second-jeton', $this->coffre()->lire(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN));
    }

    public function testEtatSansDevoilerLaValeur(): void
    {
        $coffre = $this->coffre();
        self::assertSame(EtatSecret::Absente, $coffre->etat(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID));

        $coffre->enregistrer(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID, 'identifiant-fictif');
        self::assertSame(EtatSecret::Configuree, $coffre->etat(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID));

        $coffre->effacer(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID);
        self::assertSame(EtatSecret::Absente, $coffre->etat(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID));
    }

    public function testMasquerRemplaceToutSecretConnuDansUnMessage(): void
    {
        $coffre = $this->coffre([CoffreSecrets::ADZUNA_APP_ID => 'identifiant-env']);
        $coffre->enregistrer(CoffreSecrets::ADZUNA_APP_KEY, 'cle-saisie-fictive');

        $message = $coffre->masquer('Erreur sur https://exemple.test/?app_id=identifiant-env&app_key=cle-saisie-fictive');

        self::assertStringNotContainsString('identifiant-env', $message);
        self::assertStringNotContainsString('cle-saisie-fictive', $message);
        self::assertStringContainsString('•••', $message);
    }

    public function testMasquerRemplaceAussiLaFormeEncodeeDansUneAdresse(): void
    {
        $coffre = $this->coffre();
        $coffre->enregistrer(CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET, 'secret fictif/+=&');

        $message = $coffre->masquer('Échec : https://exemple.test/?a='.rawurlencode('secret fictif/+=&').'&b='.urlencode('secret fictif/+=&'));

        self::assertStringNotContainsString(rawurlencode('secret fictif/+=&'), $message);
        self::assertStringNotContainsString(urlencode('secret fictif/+=&'), $message);
        self::assertSame(2, substr_count($message, '•••'));
    }

    public function testUneValeurVideOuUnNomInconnuEstRefuse(): void
    {
        $coffre = $this->coffre();
        try {
            $coffre->enregistrer(CoffreSecrets::MISTRAL_API_KEY, '   ');
            self::fail('Une valeur vide ne doit pas être enregistrée.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(\InvalidArgumentException::class);
        $coffre->lire('NIMPORTE_QUOI');
    }
}
