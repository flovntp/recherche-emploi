<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Empreinte;
use App\Offre\ErreurSource;
use App\Offre\Source\Himalayas;
use App\Recherche\CritereRecherche;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Les noms de paramètres et de champs viennent de la mémoire de l'auteur (doc non lue) : voir la fixture. */
final class HimalayasTest extends TestCase
{
    private int $appels = 0;

    /** @var list<string> */
    private array $urls = [];

    private function source(?ArrayAdapter $cache = null, bool $active = true, int $statut = 200): Himalayas
    {
        $corps = (string) file_get_contents(__DIR__.'/../Fixtures/himalayas/recherche.json');
        $client = new MockHttpClient(function (string $methode, string $url) use ($corps, $statut): MockResponse {
            ++$this->appels;
            $this->urls[] = $url;

            return new MockResponse($corps, ['http_code' => $statut, 'response_headers' => ['content-type' => 'application/json']]);
        }, 'https://himalayas.app');

        return new Himalayas($client, $cache ?? new ArrayAdapter(), $active, new MockClock('2026-12-27 10:00:00'));
    }

    public function testMappeLesOffresEtRetireLesExpirees(): void
    {
        $offres = $this->source()->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertCount(1, $offres, 'l\'offre expirée est retirée');
        $o = $offres[0];
        self::assertSame('himalayas', $o->source);
        self::assertSame('Développeur PHP Senior', $o->intitule);
        self::assertSame('Exemplia', $o->entreprise);
        self::assertTrue($o->remote);
        self::assertNull($o->lieu);
        self::assertSame('Temps plein', $o->contrat);
        self::assertSame("50\u{202F}000 – 60\u{202F}000 EUR/an", $o->salaireTexte);
        self::assertSame(50000, $o->salaireMin);
        self::assertSame('EUR', $o->salaireDevise);
        self::assertSame('https://himalayas.app/companies/exemplia/jobs/developpeur-php-senior', $o->url, 'lien visible vers l\'annonce sur himalayas.app');
        self::assertStringContainsString('Postuler : https://himalayas.app/apply/exemplia-php-1', (string) $o->description, 'applicationLink repris tel quel');
        self::assertStringNotContainsString('<b>', (string) $o->description);
        self::assertSame("Missions\nConcevoir des API\nRelire le code & le tester", $o->texteComplet);
        self::assertSame('2025-12-23', $o->publieeLe?->format('Y-m-d'));
    }

    public function testContratFreelanceSansSalaire(): void
    {
        $o = $this->source()->chercher(new CritereRecherche('Consultant', true))[0];

        self::assertSame('Freelance', $o->contrat);
        self::assertNull($o->salaireTexte);
        self::assertStringNotContainsString('Postuler', (string) $o->description, 'même lien : pas de doublon');
    }

    public function testAnnonceSansLienValideIgnoree(): void
    {
        self::assertSame([], $this->source()->chercher(new CritereRecherche('Sans lien', true)));
    }

    public function testRequeteAvecMotCleEtPays(): void
    {
        $this->source()->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertStringContainsString('/jobs/api/search?', $this->urls[0]);
        self::assertStringContainsString('country=FR', $this->urls[0]);
        self::assertMatchesRegularExpression('/q=D(%C3%A9|é)veloppeur(\+|%20)PHP/', $this->urls[0]);
    }

    public function testUnAppelParMotCleEtCacheEntreExecutions(): void
    {
        $cache = new ArrayAdapter();
        $source = $this->source($cache);
        $source->chercher(new CritereRecherche('PHP', true));
        $source->chercher(new CritereRecherche('PHP', true));
        $this->source($cache)->chercher(new CritereRecherche('PHP', true));
        self::assertSame(1, $this->appels);

        $source->chercher(new CritereRecherche('Symfony', true));
        self::assertSame(2, $this->appels, 'un autre mot-clé fait un autre appel');
    }

    public function testUneListeGardeeAvantLeTexteCompletEstRetelechargee(): void
    {
        $cache = new ArrayAdapter();
        $cache->save($cache->getItem('himalayas.'.sha1(Empreinte::normaliser('Développeur PHP')))->set([]));

        $offres = $this->source($cache)->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertSame(1, $this->appels);
        self::assertNotNull($offres[0]->texteComplet);
    }

    public function testRienEnVilleRayonNiQuandCoupee(): void
    {
        self::assertSame([], $this->source()->chercher(new CritereRecherche('PHP', false, 'Exempleville', 30)));
        $coupee = $this->source(null, false);
        self::assertFalse($coupee->estConfiguree());
        self::assertSame([], $coupee->chercher(new CritereRecherche('PHP', true)));
        self::assertSame(0, $this->appels);
    }

    public function testErreurHttpLisibleSansNouvelAppel(): void
    {
        $source = $this->source(null, true, 429);

        for ($i = 0; $i < 2; ++$i) {
            try {
                $source->chercher(new CritereRecherche('PHP', true));
                self::fail('Une ErreurSource était attendue.');
            } catch (ErreurSource $e) {
                self::assertStringContainsString('Himalayas a répondu une erreur (HTTP 429)', $e->getMessage());
                self::assertStringNotContainsString('himalayas.app', $e->getMessage());
            }
        }
        self::assertSame(1, $this->appels);
    }
}
