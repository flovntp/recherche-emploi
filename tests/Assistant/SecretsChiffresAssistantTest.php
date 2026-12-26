<?php

declare(strict_types=1);

namespace App\Tests\Assistant;

use App\Configuration\CoffreSecrets;
use App\Offre\RegistreSources;
use App\Tests\Support\Montage;
use App\Tests\Support\SourceFactice;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Log\Logger;

/** Secrets chiffrés : clé maîtresse absente sans erreur 500, et aucune fuite dans les pages, les messages ni les journaux. */
final class SecretsChiffresAssistantTest extends WebTestCase
{
    private const ID_ADZUNA = 'identifiant-adzuna-fictif-reconnaissable';
    private const CLE_ADZUNA = 'cle-adzuna-fictive-reconnaissable-9f3';

    private string $dossier;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-secrets-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        $this->definirCle(Montage::CLE_FICTIVE);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    private function definirCle(string $cle): void
    {
        $_ENV['APP_CLE_SECRETS'] = $_SERVER['APP_CLE_SECRETS'] = $cle;
    }

    private function demarrer(?string $erreurSource, string $cle): void
    {
        $this->definirCle($cle);
        $this->client = static::createClient();
        $this->client->disableReboot();
        $conteneur = static::getContainer();
        $em = $conteneur->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        $conteneur->set(RegistreSources::class, new RegistreSources([new SourceFactice('adzuna', $erreurSource)]));

        $journal = $conteneur->get('logger');
        self::assertInstanceOf(Logger::class, $journal);
        $journal->enableDebug();
    }

    /** Lignes écrites dans le journal de Symfony (gardées en mémoire grâce à enableDebug), contexte compris. */
    private function journal(): string
    {
        $lignes = array_map(
            static fn (array $l): string => $l['message'].' '.json_encode($l['context'] ?? [], JSON_PARTIAL_OUTPUT_ON_ERROR),
            static::getContainer()->get('logger')->getLogs(),
        );

        return implode("\n", $lignes);
    }

    private function enregistrerAdzuna(): void
    {
        $jeton = (string) $this->client->request('GET', '/assistant/etape/3')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/sources/adzuna', ['_token' => $jeton, 'champs' => [
            CoffreSecrets::ADZUNA_APP_ID => self::ID_ADZUNA,
            CoffreSecrets::ADZUNA_APP_KEY => self::CLE_ADZUNA,
        ]]);
    }

    private function contenu(string $adresse): string
    {
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    public function testSansCleMaitresseLEtapeDesSourcesAfficheLeMessageAuLieuDePlanter(): void
    {
        $this->demarrer(null, '');

        $this->enregistrerAdzuna();

        self::assertResponseRedirects('/assistant/etape/3');
        $page = $this->contenu('/assistant/etape/3');
        self::assertStringContainsString('app:secrets:generer-cle', $page);
        self::assertStringContainsString('.env.local', $page);
        self::assertStringNotContainsString(self::CLE_ADZUNA, $page);
        $brut = static::getContainer()->get('doctrine')->getConnection()->fetchAllKeyValue('SELECT nom, valeur FROM secret_enregistre');
        self::assertSame([], $brut, 'rien n\'est enregistré sans clé maîtresse');
        $this->contenu('/reglages');
    }

    public function testLeJetonDeLEtapeAgentSansCleMaitresseAfficheLeMessage(): void
    {
        $this->demarrer(null, '');
        $jeton = (string) $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/assistant/fournisseur/claude/tester', ['_token' => $jeton, 'secret' => 'jeton-claude-fictif-a-ne-jamais-afficher']);

        self::assertResponseRedirects('/assistant/etape/1');
        $page = $this->contenu('/assistant/etape/1');
        self::assertStringContainsString('app:secrets:generer-cle', $page);
        self::assertStringNotContainsString('jeton-claude-fictif-a-ne-jamais-afficher', $page);
    }

    public function testAucuneFuiteDansLesPagesLesMessagesNiLesJournauxApresUneSourceEnEchec(): void
    {
        $this->demarrer('Erreur HTTP 401 pour app_id='.self::ID_ADZUNA.'&app_key='.self::CLE_ADZUNA, Montage::CLE_FICTIVE);

        $this->enregistrerAdzuna();

        self::assertResponseRedirects('/assistant/etape/3');
        $pages = [$this->contenu('/assistant/etape/3'), $this->contenu('/reglages'), $this->contenu('/assistant/etape/3')];
        foreach ($pages as $page) {
            self::assertStringNotContainsString(self::CLE_ADZUNA, $page);
            self::assertStringNotContainsString(self::ID_ADZUNA, $page);
        }
        $brut = static::getContainer()->get('doctrine')->getConnection()->fetchAllKeyValue('SELECT nom, valeur FROM secret_enregistre');
        self::assertCount(2, $brut);
        foreach ($brut as $valeur) {
            self::assertStringStartsWith('v1:', $valeur);
        }
        self::assertNotNull(static::getContainer()->get(CoffreSecrets::class)->lire(CoffreSecrets::ADZUNA_APP_KEY));
        self::assertStringNotContainsString(self::CLE_ADZUNA, $this->journal());
        self::assertStringNotContainsString(self::ID_ADZUNA, $this->journal());
        self::assertStringNotContainsString(self::CLE_ADZUNA, (string) $this->client->getResponse()->getContent());
    }
}
