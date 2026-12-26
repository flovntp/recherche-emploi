<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Configuration\CoffreSecrets;
use App\Offre\ErreurSource;
use App\Offre\Source\Adzuna;
use App\Recherche\CritereRecherche;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AdzunaTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    private function source(MockResponse $reponse, ?string $cle = 'cle-secrete'): Adzuna
    {
        $client = new MockHttpClient(function (string $methode, string $url) use ($reponse): MockResponse {
            $this->urls[] = $url;

            return $reponse;
        }, 'https://api.adzuna.com');

        return new Adzuna($client, Montage::coffre([CoffreSecrets::ADZUNA_APP_ID => 'id-fictif', CoffreSecrets::ADZUNA_APP_KEY => $cle]), 'fr');
    }

    private function fixture(): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../Fixtures/adzuna/recherche.json'), ['response_headers' => ['content-type' => 'application/json']]);
    }

    public function testMappeLesOffresEnZone(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Développeur PHP', false, 'Exempleville', 30));

        self::assertCount(2, $offres, 'l\'annonce sans identifiant est ignorée');
        $php = $offres[0];
        self::assertSame('adzuna', $php->source);
        self::assertSame('4001', $php->idExterne);
        self::assertSame('Développeur PHP Senior (H/F)', $php->intitule);
        self::assertSame('Acme', $php->entreprise);
        self::assertSame('Exempleville (75)', $php->lieu);
        self::assertFalse($php->remote);
        self::assertSame('CDI', $php->contrat);
        self::assertSame(52000, $php->salaireMin);
        self::assertSame(60000, $php->salaireMax);
        self::assertSame("52\u{202F}000 – 60\u{202F}000 € brut/an", $php->salaireTexte);
        self::assertSame('2026-12-22', $php->publieeLe?->format('Y-m-d'));
        self::assertSame('https://www.adzuna.fr/details/4001', $php->url);
        self::assertStringNotContainsString('<b>', (string) $php->description);
    }

    public function testSalairePredictifIgnore(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Symfony', false, 'Exempleville', 30));

        self::assertSame('CDD', $offres[1]->contrat);
        self::assertNull($offres[1]->salaireMin);
        self::assertNull($offres[1]->salaireTexte);
    }

    public function testRequeteEnZoneEtRemote(): void
    {
        $source = $this->source($this->fixture());
        $source->chercher(new CritereRecherche('Développeur PHP', false, 'Exempleville', 30));
        $source->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertStringContainsString('/v1/api/jobs/fr/search/1?', $this->urls[0]);
        self::assertStringContainsString('where=Exempleville', $this->urls[0]);
        self::assertStringContainsString('distance=30', $this->urls[0]);
        self::assertStringNotContainsString('what_or', $this->urls[0]);
        self::assertStringContainsString('what_or=', $this->urls[1]);
        self::assertStringNotContainsString('where=', $this->urls[1], 'le full remote n\'a pas de zone');
    }

    public function testRemoteMarqueLesOffres(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertTrue($offres[0]->remote);
        self::assertNull($offres[0]->lieu);
    }

    public function testResultatCompletQuandCountEstAtteint(): void
    {
        self::assertTrue($this->source($this->fixture())->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testResultatTronqueQuandCountDepasseLesResultatsRecus(): void
    {
        $reponse = new MockResponse('{"count":240,"results":[{"id":"1","title":"Poste A"},{"id":"2","title":"Poste B"}]}', ['response_headers' => ['content-type' => 'application/json']]);

        $resultat = $this->source($reponse)->rechercher(new CritereRecherche('PHP', true));

        self::assertCount(2, $resultat->offres);
        self::assertFalse($resultat->complet);
    }

    public function testNonConfigureeSansCle(): void
    {
        self::assertFalse($this->source($this->fixture(), null)->estConfiguree());
        self::assertFalse($this->source($this->fixture(), '')->estConfiguree());
        self::assertTrue($this->source($this->fixture())->estConfiguree());
    }

    public function testErreurHttpSansFuiteDeCle(): void
    {
        $source = $this->source(new MockResponse('{}', ['http_code' => 401]));

        try {
            $source->chercher(new CritereRecherche('PHP', true));
            self::fail('Une ErreurSource était attendue.');
        } catch (ErreurSource $e) {
            self::assertStringContainsString('HTTP 401', $e->getMessage());
            self::assertStringNotContainsString('cle-secrete', $e->getMessage());
        }
    }
}
