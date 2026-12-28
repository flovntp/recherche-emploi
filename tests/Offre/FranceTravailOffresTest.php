<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\FranceTravail\GeocodeurCommune;
use App\Configuration\CoffreSecrets;
use App\FranceTravail\JetonFranceTravail;
use App\Tests\Support\Montage;
use App\Offre\ErreurSource;
use App\Offre\Source\FranceTravailOffres;
use App\Recherche\CritereRecherche;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FranceTravailOffresTest extends TestCase
{
    private const URL_JETON = 'https://auth.exemple.test/token';

    /** @var list<string> */
    private array $appels = [];
    private int $jetons = 0;

    private function client(?string $recherche = null, int $statutRecherche = 200): MockHttpClient
    {
        return new MockHttpClient(function (string $methode, string $url, array $options) use ($recherche, $statutRecherche): MockResponse {
            $this->appels[] = $url;
            if (self::URL_JETON === $url) {
                ++$this->jetons;

                return new MockResponse('{"access_token":"jeton-fictif","expires_in":1499}');
            }
            if (str_contains($url, '/search')) {
                $entetes = implode(' ', $options['headers'] ?? []);
                self::assertStringContainsString('Bearer jeton-fictif', $entetes);

                return new MockResponse($recherche ?? '', ['http_code' => $statutRecherche]);
            }

            return new MockResponse('');
        }, 'https://api.exemple.test');
    }

    private function source(MockHttpClient $client, ?string $identifiant = 'id-fictif'): FranceTravailOffres
    {
        $cache = new ArrayAdapter();
        $jeton = new JetonFranceTravail($client, $cache, Montage::coffre([CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => $identifiant, CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'secret-fictif']), self::URL_JETON);
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[{"code":"99999"}]'), 'https://geo.exemple.test'), $cache);

        return new FranceTravailOffres($client, $jeton, $geo, 'scope-a scope-b');
    }

    private function offres(): string
    {
        return (string) file_get_contents(__DIR__.'/../Fixtures/france_travail/offres.json');
    }

    public function testMappeLesOffresEnZone(): void
    {
        $offres = $this->source($this->client($this->offres()))->chercher(new CritereRecherche('PHP', false, 'Exempleville', 20));

        self::assertCount(2, $offres);
        self::assertSame('FT001', $offres[0]->idExterne);
        self::assertSame('ACME', $offres[0]->entreprise);
        self::assertSame('75 - Exempleville', $offres[0]->lieu);
        self::assertFalse($offres[0]->remote);
        self::assertSame('CDI', $offres[0]->contrat);
        self::assertSame('Poste en télétravail complet pour Acme.', $offres[0]->texteComplet);
        self::assertSame('Annuel de 52000,00 Euros à 60000,00 Euros', $offres[0]->salaireTexte);
        self::assertSame('2026-12-23', $offres[0]->publieeLe?->format('Y-m-d'));
        self::assertNull($offres[1]->url, 'un lien javascript: est refusé');
        self::assertContains('/partenaire/offresdemploi/v2/offres/search?motsCles=PHP&range=0-49&publieeDepuis=31&sort=1&commune=99999&distance=20', array_map(static fn (string $u): string => str_replace('https://api.exemple.test', '', $u), $this->appels));
    }

    public function testRemoteGardeSeulementLesAnnoncesTeletravail(): void
    {
        $offres = $this->source($this->client($this->offres()))->chercher(new CritereRecherche('PHP', true));

        self::assertCount(1, $offres);
        self::assertTrue($offres[0]->remote);
        self::assertNull($offres[0]->lieu);
        self::assertStringNotContainsString('commune=', implode(' ', $this->appels), 'pas de zone en full remote');
    }

    public function testResultatCompletSansEnteteDePlage(): void
    {
        self::assertTrue($this->source($this->client($this->offres()))->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testResultatTronqueSurCode206(): void
    {
        $source = $this->source($this->client($this->offres(), 206));

        self::assertFalse($source->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testResultatTronqueSurContentRange(): void
    {
        $client = new MockHttpClient(static function (string $methode, string $url): MockResponse {
            if (str_contains($url, '/search')) {
                return new MockResponse((string) file_get_contents(__DIR__.'/../Fixtures/france_travail/offres.json'), ['response_headers' => ['content-range' => 'offres 0-49/1234']]);
            }

            return new MockResponse('{"access_token":"jeton-fictif","expires_in":1499}');
        }, 'https://api.exemple.test');

        self::assertFalse($this->source($client)->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testAucunResultat(): void
    {
        $offres = $this->source($this->client(null, 204))->chercher(new CritereRecherche('PHP', true));

        self::assertSame([], $offres);
    }

    public function testJetonMisEnCache(): void
    {
        $source = $this->source($this->client($this->offres()));
        $source->chercher(new CritereRecherche('PHP', true));
        $source->chercher(new CritereRecherche('Symfony', true));

        self::assertSame(1, $this->jetons);
    }

    public function testSansIdentifiantsLaSourceEstInactive(): void
    {
        $source = $this->source($this->client($this->offres()), null);

        self::assertFalse($source->estConfiguree());
        $this->expectException(ErreurSource::class);
        $this->expectExceptionMessage('non configurée');
        $source->chercher(new CritereRecherche('PHP', true));
    }

    public function testErreurDeLaSource(): void
    {
        $this->expectException(ErreurSource::class);
        $this->expectExceptionMessage('HTTP 500');
        $this->source($this->client('{}', 500))->chercher(new CritereRecherche('PHP', true));
    }
}
