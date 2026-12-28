<?php

declare(strict_types=1);

namespace App\Tests\Devise;

use App\Devise\TauxDeChange;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Lecture des taux de la BCE : XML fictif, aucun réseau. */
final class TauxDeChangeTest extends TestCase
{
    private const XML = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
            <gesmes:subject>Reference rates</gesmes:subject>
            <Cube><Cube time="2026-12-24"><Cube currency="USD" rate="1.25"/><Cube currency="CAD" rate="1.60"/></Cube></Cube>
        </gesmes:Envelope>
        XML;

    private MockClock $horloge;
    private ArrayAdapter $cache;
    private int $appels = 0;

    protected function setUp(): void
    {
        $this->horloge = new MockClock();
        $this->cache = new ArrayAdapter(clock: $this->horloge);
    }

    /** Un service neuf (comme à la requête suivante), sur le même cache. */
    private function taux(string $corps = self::XML, int $code = 200): TauxDeChange
    {
        $client = new MockHttpClient(function () use ($corps, $code): MockResponse {
            ++$this->appels;

            return new MockResponse($corps, ['http_code' => $code]);
        }, 'https://exemple.test');

        return new TauxDeChange($client, $this->cache, new NullLogger());
    }

    public function testConvertitDepuisLeXmlSansAppelPourLEuro(): void
    {
        $taux = $this->taux();

        self::assertSame(1000, $taux->enEuros(1000, 'EUR'));
        self::assertSame(1000, $taux->enEuros(1000, null));
        self::assertSame(0, $this->appels);
        self::assertSame(46875, $taux->enEuros(75000, 'CAD'));
        self::assertSame(800, $taux->enEuros(1000, 'USD'));
        self::assertNull($taux->enEuros(1000, 'XYZ'));
        self::assertSame(1, $this->appels);
    }

    public function testGardeLesTauxUnJourPuisSertLesDerniersSiLaBceNeRepondPas(): void
    {
        $this->taux()->enEuros(1, 'CAD');
        $this->horloge->sleep(3600);
        self::assertSame(625, $this->taux()->enEuros(1000, 'CAD'));
        self::assertSame(1, $this->appels);

        $this->horloge->sleep(86400);
        self::assertSame(625, $this->taux('', 500)->enEuros(1000, 'CAD'));
        self::assertSame(625, $this->taux('', 500)->enEuros(1000, 'CAD'));
        self::assertSame(2, $this->appels, 'l\'échec est mémorisé : pas de nouvel appel à chaque affichage');

        $this->horloge->sleep(601);
        $this->taux('', 500)->enEuros(1000, 'CAD');
        self::assertSame(3, $this->appels);
    }

    public function testSansAucunTauxConnuRienNEstConverti(): void
    {
        self::assertNull($this->taux('', 500)->enEuros(1000, 'CAD'));
    }

    public function testRefuseUnXmlIllisibleOuAvecDoctype(): void
    {
        self::assertNull($this->taux('<html>')->enEuros(1000, 'CAD'));
        $this->cache->clear();
        $piege = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY t "2">]><x><Cube currency="CAD" rate="&t;"/></x>';

        self::assertNull($this->taux($piege)->enEuros(1000, 'CAD'));
    }
}
