<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\ErreurSource;
use App\Offre\Source\Remotive;
use App\Recherche\CritereRecherche;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RemotiveTest extends TestCase
{
    private int $appels = 0;

    private function source(?ArrayAdapter $cache = null, bool $active = true, int $statut = 200): Remotive
    {
        $corps = (string) file_get_contents(__DIR__.'/../Fixtures/remotive/offres.json');
        $client = new MockHttpClient(function () use ($corps, $statut): MockResponse {
            ++$this->appels;

            return new MockResponse($corps, ['http_code' => $statut, 'response_headers' => ['content-type' => 'application/json']]);
        }, 'https://remotive.com');

        return new Remotive($client, $cache ?? new ArrayAdapter(), $active);
    }

    public function testMappeLesOffres(): void
    {
        $offres = $this->source()->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertCount(1, $offres);
        $o = $offres[0];
        self::assertSame('remotive', $o->source);
        self::assertSame('9001', $o->idExterne);
        self::assertSame('Développeur PHP Senior', $o->intitule);
        self::assertSame('Exemplia', $o->entreprise);
        self::assertNull($o->lieu);
        self::assertTrue($o->remote);
        self::assertSame('Temps plein', $o->contrat);
        self::assertSame('50k-60k EUR', $o->salaireTexte);
        self::assertSame('2026-12-23', $o->publieeLe?->format('Y-m-d'));
        self::assertSame('https://remotive.com/remote-jobs/software-dev/developpeur-php-9001', $o->url);
        self::assertStringNotContainsString('<b>', (string) $o->description);
        self::assertSame('Rejoignez Exemplia en télétravail.', $o->texteComplet);
    }

    public function testFiltreLocalSansAccentNiCasse(): void
    {
        $source = $this->source();

        self::assertCount(1, $source->chercher(new CritereRecherche('DEVELOPPEUR php', true)));
        self::assertSame('Freelance', $source->chercher(new CritereRecherche('consultant', true))[0]->contrat);
        self::assertSame([], $source->chercher(new CritereRecherche('Cuisinier', true)));
    }

    public function testLienInvalideEtAnnonceSansTitre(): void
    {
        $source = $this->source();
        $offres = $source->chercher(new CritereRecherche('Designer', true));

        self::assertCount(1, $offres);
        self::assertNull($offres[0]->url, 'le lien javascript: est refusé');
        self::assertSame('Temps partiel', $offres[0]->contrat);
        self::assertSame([], $source->chercher(new CritereRecherche('Sansnom', true)));
    }

    public function testUnSeulAppelPourPlusieursRecherches(): void
    {
        $source = $this->source();
        $source->chercher(new CritereRecherche('PHP', true));
        $source->chercher(new CritereRecherche('Symfony', true));
        $source->chercher(new CritereRecherche('Designer', true));

        self::assertSame(1, $this->appels);
    }

    public function testCacheReutiliseEntreExecutions(): void
    {
        $cache = new ArrayAdapter();
        $this->source($cache)->chercher(new CritereRecherche('PHP', true));
        $offres = $this->source($cache)->chercher(new CritereRecherche('PHP', true));

        self::assertSame(1, $this->appels, 'la deuxième exécution lit le cache de moins de 6 h');
        self::assertCount(1, $offres);
    }

    public function testResultatToujoursComplet(): void
    {
        self::assertTrue($this->source()->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testRienEnVilleRayon(): void
    {
        $source = $this->source();

        self::assertSame([], $source->chercher(new CritereRecherche('PHP', false, 'Exempleville', 30)));
        self::assertSame(0, $this->appels);
    }

    public function testCoupeeParVariable(): void
    {
        $source = $this->source(null, false);

        self::assertFalse($source->estConfiguree());
        self::assertSame([], $source->chercher(new CritereRecherche('PHP', true)));
        self::assertSame(0, $this->appels);
    }

    public function testErreurHttpSansAdresseEtSansNouvelAppel(): void
    {
        $source = $this->source(null, true, 429);

        for ($i = 0; $i < 2; ++$i) {
            try {
                $source->chercher(new CritereRecherche('PHP', true));
                self::fail('Une ErreurSource était attendue.');
            } catch (ErreurSource $e) {
                self::assertStringContainsString('HTTP 429', $e->getMessage());
                self::assertStringNotContainsString('remotive.com', $e->getMessage());
            }
        }
        self::assertSame(1, $this->appels);
    }
}
