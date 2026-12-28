<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\ErreurSource;
use App\Offre\Source\Jobicy;
use App\Recherche\CritereRecherche;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class JobicyTest extends TestCase
{
    private int $appels = 0;

    /** @var list<string> */
    private array $urls = [];

    private function source(?ArrayAdapter $cache = null, bool $active = true, int $statut = 200): Jobicy
    {
        $corps = (string) file_get_contents(__DIR__.'/../Fixtures/jobicy/offres.json');
        $client = new MockHttpClient(function (string $methode, string $url) use ($corps, $statut): MockResponse {
            ++$this->appels;
            $this->urls[] = $url;

            return new MockResponse($corps, ['http_code' => $statut, 'response_headers' => ['content-type' => 'application/json']]);
        }, 'https://jobicy.com');

        return new Jobicy($client, $cache ?? new ArrayAdapter(), $active);
    }

    public function testMappeLesOffres(): void
    {
        $offres = $this->source()->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertCount(1, $offres);
        $o = $offres[0];
        self::assertSame('jobicy', $o->source);
        self::assertSame('7001', $o->idExterne);
        self::assertSame('Exemplia', $o->entreprise);
        self::assertTrue($o->remote);
        self::assertSame('Temps plein', $o->contrat, 'jobType en liste');
        self::assertSame("50\u{202F}000 – 60\u{202F}000 EUR/an", $o->salaireTexte);
        self::assertSame('EUR', $o->salaireDevise);
        self::assertSame('2026-12-23', $o->publieeLe?->format('Y-m-d'));
        self::assertSame('https://jobicy.com/jobs/7001-developpeur-php', $o->url);
        self::assertStringNotContainsString('<b>', (string) $o->description);
        self::assertSame("Concevoir des API\nRelire le code & le tester", $o->texteComplet);
    }

    public function testTypeEnTexteLienInvalideEtAnnonceSansTitre(): void
    {
        $source = $this->source();

        self::assertSame('Freelance', $source->chercher(new CritereRecherche('Consultant', true))[0]->contrat);
        $design = $source->chercher(new CritereRecherche('Designer', true));
        self::assertNull($design[0]->url, 'le lien javascript: est refusé');
        self::assertSame('Temps partiel', $design[0]->contrat);
        self::assertSame([], $source->chercher(new CritereRecherche('Sansnom', true)));
    }

    public function testRequeteFranceEtUnSeulAppel(): void
    {
        $cache = new ArrayAdapter();
        $source = $this->source($cache);
        $source->chercher(new CritereRecherche('PHP', true));
        $source->chercher(new CritereRecherche('Symfony', true));
        $this->source($cache)->chercher(new CritereRecherche('PHP', true));

        self::assertSame(1, $this->appels);
        self::assertStringContainsString('/api/v2/remote-jobs?', $this->urls[0]);
        self::assertStringContainsString('geo=france', $this->urls[0]);
        self::assertStringContainsString('count=50', $this->urls[0]);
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
        $source = $this->source(null, true, 503);

        for ($i = 0; $i < 2; ++$i) {
            try {
                $source->chercher(new CritereRecherche('PHP', true));
                self::fail('Une ErreurSource était attendue.');
            } catch (ErreurSource $e) {
                self::assertStringContainsString('Jobicy a répondu une erreur (HTTP 503)', $e->getMessage());
            }
        }
        self::assertSame(1, $this->appels);
    }
}
