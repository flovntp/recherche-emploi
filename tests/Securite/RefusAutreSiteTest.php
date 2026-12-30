<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Discussion\MessageDiscussion;
use App\Securite\RefusAutreSite;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** Une page d'un autre site ouverte dans le navigateur ne peut pas envoyer de requête à l'appli (elle n'a pas de connexion). */
final class RefusAutreSiteTest extends NavigateurTestCase
{
    private const NAVIGATION = ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document'];
    private const CROSS_SITE = ['HTTP_SEC_FETCH_SITE' => 'cross-site'];
    private const AUTRE_SITE = 'https://site-pirate.example';
    private const LOCAL = 'http://localhost:8088/discussion/message';
    private const TAILSCALE = 'http://emploi.exemple.ts.net/discussion/message';

    /** @param array<string, string> $entetes */
    #[DataProvider('requetes')]
    public function testChaqueLigneDeLaRegleEstAppliquee(string $methode, string $url, array $entetes, bool $accepte): void
    {
        $evenement = $this->evenement($methode, $url, $entetes);

        (new RefusAutreSite())->surRequete($evenement);

        self::assertSame($accepte ? null : 403, $evenement->getResponse()?->getStatusCode());
    }

    /** @return iterable<string, array{string, string, array<string, string>, bool}> */
    public static function requetes(): iterable
    {
        yield from self::avecSecFetchSite();
        yield from self::sansSecFetchSite();
    }

    /** @return iterable<string, array{string, string, array<string, string>, bool}> */
    private static function avecSecFetchSite(): iterable
    {
        yield 'POST de la même origine' => ['POST', self::LOCAL, ['HTTP_SEC_FETCH_SITE' => 'same-origin'], true];
        yield 'POST saisi dans la barre d\'adresse (none)' => ['POST', self::LOCAL, ['HTTP_SEC_FETCH_SITE' => 'none'], true];
        yield 'POST d\'un autre site' => ['POST', self::LOCAL, self::CROSS_SITE, false];
        yield 'POST d\'un sous-domaine (same-site)' => ['POST', self::LOCAL, ['HTTP_SEC_FETCH_SITE' => 'same-site'], false];
        yield 'valeur inconnue' => ['POST', self::LOCAL, ['HTTP_SEC_FETCH_SITE' => 'bidon'], false];
        yield 'formulaire POST d\'un autre site' => ['POST', self::LOCAL, self::CROSS_SITE + self::NAVIGATION, false];
        yield 'OPTIONS d\'un autre site' => ['OPTIONS', self::LOCAL, self::CROSS_SITE, false];
        yield 'GET d\'un autre site, lu par un script' => ['GET', self::LOCAL, self::CROSS_SITE + ['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty'], false];
        yield 'GET d\'un autre site dans une iframe' => ['GET', self::LOCAL, self::CROSS_SITE + ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'iframe'], false];
        yield 'GET d\'un autre site comme image' => ['GET', self::LOCAL, self::CROSS_SITE + ['HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_SEC_FETCH_DEST' => 'image'], false];
        yield 'GET navigate sans destination' => ['GET', self::LOCAL, self::CROSS_SITE + ['HTTP_SEC_FETCH_MODE' => 'navigate'], false];
        yield 'lien suivi depuis un e-mail (GET navigate document)' => ['GET', self::LOCAL, self::CROSS_SITE + self::NAVIGATION, true];
        yield 'HEAD navigate document d\'un autre site' => ['HEAD', self::LOCAL, self::CROSS_SITE + self::NAVIGATION, true];
        yield 'lien suivi depuis un sous-domaine (same-site)' => ['GET', self::LOCAL, ['HTTP_SEC_FETCH_SITE' => 'same-site'] + self::NAVIGATION, true];
    }

    /** @return iterable<string, array{string, string, array<string, string>, bool}> */
    private static function sansSecFetchSite(): iterable
    {
        yield 'POST sans Origin' => ['POST', self::LOCAL, [], true];
        yield 'POST avec l\'Origin de l\'appli' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => 'http://localhost:8088'], true];
        yield 'POST, casse et schéma de l\'Origin ignorés' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => 'HTTPS://LocalHost:8088'], true];
        yield 'POST Tailscale, Origin https et Host en HTTP' => ['POST', self::TAILSCALE, ['HTTP_ORIGIN' => 'https://emploi.exemple.ts.net'], true];
        yield 'POST avec l\'Origin d\'un autre site' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => self::AUTRE_SITE], false];
        yield 'POST d\'un autre port de localhost' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => 'http://localhost:9999'], false];
        yield 'POST d\'un hôte qui commence comme le nôtre' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => 'http://localhost.site-pirate.example:8088'], false];
        yield 'POST Tailscale d\'un hôte qui commence comme le nôtre' => ['POST', self::TAILSCALE, ['HTTP_ORIGIN' => 'https://emploi.exemple.ts.net.site-pirate.example'], false];
        yield 'POST avec Origin null' => ['POST', self::LOCAL, ['HTTP_ORIGIN' => 'null'], false];
        yield 'DELETE d\'un autre site' => ['DELETE', self::LOCAL, ['HTTP_ORIGIN' => self::AUTRE_SITE], false];
        yield 'PUT avec Origin null' => ['PUT', self::LOCAL, ['HTTP_ORIGIN' => 'null'], false];
        yield 'GET avec l\'Origin d\'un autre site' => ['GET', self::LOCAL, ['HTTP_ORIGIN' => self::AUTRE_SITE], true];
        yield 'HEAD avec Origin null' => ['HEAD', self::LOCAL, ['HTTP_ORIGIN' => 'null'], true];
        yield 'OPTIONS avec l\'Origin d\'un autre site' => ['OPTIONS', self::LOCAL, ['HTTP_ORIGIN' => self::AUTRE_SITE], true];
    }

    public function testLeRefusEstUnTexteSimpleSansCookie(): void
    {
        $evenement = $this->evenement('POST', self::LOCAL, self::CROSS_SITE);

        (new RefusAutreSite())->surRequete($evenement);

        $reponse = $evenement->getResponse();
        self::assertSame(RefusAutreSite::MESSAGE, $reponse?->getContent());
        self::assertStringStartsWith('text/plain', (string) $reponse?->headers->get('Content-Type'));
        self::assertSame([], $reponse?->headers->getCookies());
    }

    public function testUnPostDUnAutreSiteNEnregistreRienEtNeDonneNiSessionNiCookie(): void
    {
        $this->client->request('POST', '/discussion/message', ['message' => 'Bonjour', '_token' => 'faux'], [], self::CROSS_SITE + self::NAVIGATION + ['HTTP_ORIGIN' => self::AUTRE_SITE]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(RefusAutreSite::MESSAGE, $this->contenu());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertSame(0, $this->em()->getRepository(MessageDiscussion::class)->count([]));
    }

    public function testUneSuppressionDeConversationDUnAutreSiteNeSupprimeRien(): void
    {
        $connexion = $this->em()->getConnection();
        $connexion->executeStatement('INSERT INTO discussion_session (id, titre, rang, contexte_neuf) VALUES (7, ?, 1, 0)', ['Relances Acme Exemple']);
        $connexion->executeStatement('INSERT INTO discussion_message (role, texte, cree_le, conversation_id) VALUES (?, ?, ?, 7)', ['utilisateur', 'Bonjour', '2026-12-27 10:00:00']);

        $this->client->request('POST', '/discussion/conversations/7/supprimer', ['_token' => 'faux'], [], self::CROSS_SITE + self::NAVIGATION + ['HTTP_ORIGIN' => self::AUTRE_SITE]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(RefusAutreSite::MESSAGE, $this->contenu());
        self::assertSame(1, $this->em()->getRepository(MessageDiscussion::class)->count([]));
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM discussion_session'));
    }

    /** @param array<string, string> $entetes */
    private function evenement(string $methode, string $url, array $entetes): RequestEvent
    {
        $requete = Request::create($url, $methode, server: $entetes);

        return new RequestEvent($this->createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST);
    }
}
