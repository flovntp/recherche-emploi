<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\TableSecrets;
use App\Notification\AbonnementPush;
use App\Notification\ClesVapid;
use App\Notification\MessagePush;
use App\Notification\PasserelleMinishlink;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use Nyholm\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** La vraie passerelle, avec un client HTTP simulé : aucun réseau, clés jetables créées à chaque essai. */
final class PasserelleMinishlinkTest extends BaseDeDonneesTestCase
{
    public function testEnvoieLeTopicHacheEtUneRaisonSansEndpoint(): void
    {
        $cles = VAPID::createVapidKeys();
        $coffre = new CoffreSecrets([], new TableSecrets($this->em), new MockClock('2026-12-27 10:00:00'), new ChiffreurSecrets(Montage::CLE_FICTIVE));
        $coffre->enregistrer(CoffreSecrets::VAPID_PUBLIC_KEY, $cles['publicKey']);
        $coffre->enregistrer(CoffreSecrets::VAPID_PRIVATE_KEY, $cles['privateKey']);
        $client = new class implements ClientInterface {
            /** @var list<RequestInterface> */
            public array $requetes = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requetes[] = $request;

                return new Response(400, [], '{"reason":"BadWebPushTopic"}');
            }
        };
        $passerelle = new PasserelleMinishlink(new ClesVapid($coffre, 'mailto:test@exemple.invalid', 'http://localhost'), new NullLogger(), $client);
        $auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        // Une clé publique P-256 jetable sert de p256dh : un point valide pour le chiffrement.
        $abonnement = new AbonnementPush('https://web.push.apple.com/chemin-secret-fictif', VAPID::createVapidKeys()['publicKey'], $auth, new \DateTimeImmutable('2026-12-27'));
        $message = new MessagePush('titre', 'corps', '/offres', 'essai');

        $rapports = $passerelle->envoyer([$abonnement], $message);

        self::assertSame($message->topic(), $client->requetes[0]->getHeaderLine('Topic'));
        self::assertSame('web.push.apple.com, 400, BadWebPushTopic', $rapports[0]->raison);
    }
}
