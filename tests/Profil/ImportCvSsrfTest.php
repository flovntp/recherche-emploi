<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Profil\ErreurProfil;
use App\Profil\ImportCvEnLigne;
use App\Profil\LecteurPdf;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Import de CV par URL : aucune requête vers le réseau local, même par DNS ou par redirection (client simulé). */
final class ImportCvSsrfTest extends TestCase
{
    private const MESSAGE = 'Les adresses du réseau local ne sont pas autorisées';
    private const PAGE = '<html><body><h1>Camille Exemple</h1><p>Développeuse PHP chez Acme depuis 2019, spécialisée Symfony et Doctrine.</p></body></html>';

    /** Résolution DNS fixée : le client protégé résout lui-même les noms, sans dépendre du réseau de la machine de test. */
    private const DNS = [
        'cv.example.org' => self::IP_PUBLIQUE,
        'public.example.org' => self::IP_PUBLIQUE,
        '127.0.0.1.nip.io' => '127.0.0.1',
    ];
    private const IP_PUBLIQUE = '93.184.216.34';

    /** @param MockResponse|list<MockResponse> $reponses */
    private function import(MockResponse|array $reponses): ImportCvEnLigne
    {
        $client = (new NoPrivateNetworkHttpClient(new MockHttpClient($reponses)))->withOptions(['resolve' => self::DNS]);

        return new ImportCvEnLigne($client, new LecteurPdf());
    }

    private function refuse(ImportCvEnLigne $import, string $adresse): void
    {
        try {
            $import->texte($adresse);
            self::fail("« $adresse » aurait dû être refusée.");
        } catch (ErreurProfil $e) {
            self::assertStringContainsString(self::MESSAGE, $e->getMessage(), $adresse);
        }
    }

    public function testRefuseLesFormesDetournees(): void
    {
        $import = $this->import(new MockResponse(self::PAGE));

        foreach (['http://2130706433/', 'http://0x7f000001/', 'http://localhost./', 'http://app.localhost/', 'http://[::1]/', 'http://10.0.0.5/cv'] as $adresse) {
            $this->refuse($import, $adresse);
        }
    }

    public function testRefuseUnNomDnsQuiPointeVersLeReseauLocal(): void
    {
        $reponse = new MockResponse(self::PAGE, ['primary_ip' => '127.0.0.1']);

        $this->refuse($this->import($reponse), 'http://127.0.0.1.nip.io/cv');
    }

    public function testRefuseUneRedirectionVersLeReseauLocal(): void
    {
        $redirection = new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'http://127.0.0.1:8000/'], 'primary_ip' => self::IP_PUBLIQUE]);
        $interne = new MockResponse(self::PAGE, ['primary_ip' => '127.0.0.1']);

        $this->refuse($this->import([$redirection, $interne]), 'https://public.example.org/cv');
    }

    public function testUneUrlPubliqueSimuleePasseToujours(): void
    {
        $reponse = new MockResponse(self::PAGE, ['response_headers' => ['content-type' => 'text/html'], 'primary_ip' => self::IP_PUBLIQUE]);

        $texte = $this->import($reponse)->texte('https://cv.example.org/camille');

        self::assertStringContainsString('Camille Exemple', $texte);
    }
}
