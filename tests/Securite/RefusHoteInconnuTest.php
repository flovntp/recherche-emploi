<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Securite\RefusHoteInconnu;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** L'appli, sans page de connexion, ne répond qu'à l'ordinateur local et à sa propre adresse. */
final class RefusHoteInconnuTest extends WebTestCase
{
    private const ADRESSE = 'https://Emploi.exemple.ts.net';

    #[DataProvider('hotes')]
    public function testSeulsLesHotesConnusPassent(string $hote, bool $accepte): void
    {
        $evenement = $this->evenement($hote);

        (new RefusHoteInconnu(self::ADRESSE))->surRequete($evenement);

        self::assertSame($accepte ? null : 400, $evenement->getResponse()?->getStatusCode());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function hotes(): iterable
    {
        yield 'localhost et son port' => ['localhost:8088', true];
        yield 'boucle locale' => ['127.0.0.1:8000', true];
        yield 'boucle locale IPv6' => ['[::1]:8000', true];
        yield 'adresse de l\'appli' => ['emploi.exemple.ts.net', true];
        yield 'adresse de l\'appli et un port' => ['emploi.exemple.ts.net:8443', true];
        yield 'site étranger' => ['site-pirate.example', false];
        yield 'site étranger sur le bon port' => ['site-pirate.example:8088', false];
        yield 'nom qui commence comme le nôtre' => ['localhost.site-pirate.example', false];
        yield 'nom qui finit comme le nôtre' => ['faux-emploi.exemple.ts.net', false];
        yield 'adresse du réseau local' => ['192.168.1.10:8088', false];
        yield 'hôte mal formé' => ['local host', false];
    }

    public function testUneAdresseDAppliVideLaisseSeulementLeLocal(): void
    {
        $refus = new RefusHoteInconnu('');
        $local = $this->evenement('localhost');
        $autre = $this->evenement('site-pirate.example');
        $refus->surRequete($local);
        $refus->surRequete($autre);

        self::assertNull($local->getResponse());
        self::assertSame(400, $autre->getResponse()?->getStatusCode());
    }

    public function testUnSiteEtrangerNeRecoitNiPageNiJetonNiSession(): void
    {
        $client = static::createClient();

        $client->request('GET', '/reglages', server: ['HTTP_HOST' => 'site-pirate.example']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(RefusHoteInconnu::MESSAGE, $client->getResponse()->getContent());
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    private function evenement(string $hote): RequestEvent
    {
        $requete = Request::create('/reglages');
        $requete->headers->set('HOST', $hote);

        return new RequestEvent($this->createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST);
    }
}
