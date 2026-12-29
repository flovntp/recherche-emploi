<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Tests\Support\NavigateurTestCase;

/** Toute réponse interdit d'être affichée dans un cadre, d'être devinée par le navigateur et de fuiter l'adresse complète. */
final class EntetesSecuriteTest extends NavigateurTestCase
{
    public function testUnePageNormalePorteLesTroisEntetes(): void
    {
        $this->client->request('GET', '/suivi');

        self::assertResponseIsSuccessful();
        $this->verifierEntetes();
    }

    public function testUneReponse403LesPorteAussi(): void
    {
        $this->client->request('POST', '/profil', [], [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(403);
        $this->verifierEntetes();
    }

    public function testUnePageIntrouvableLesPorteAussi(): void
    {
        $this->client->request('GET', '/page-qui-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        $this->verifierEntetes();
    }

    private function verifierEntetes(): void
    {
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
    }
}
