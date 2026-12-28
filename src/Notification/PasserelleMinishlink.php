<?php

declare(strict_types=1);

namespace App\Notification;

use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;

/** Envoi réel par minishlink/web-push : message chiffré (aes128gcm) et signé avec les clés VAPID du coffre. */
final class PasserelleMinishlink implements PasserelleWebPush
{
    /** Un message qui n'a pas pu être remis dans ce délai (téléphone éteint) n'a plus d'intérêt. */
    private const TTL_SECONDES = 43200;
    private const CHIFFREMENT = 'aes128gcm';

    /** @param ClientInterface|null $client null : celui que la bibliothèque trouve (les tests en donnent un, sans réseau) */
    public function __construct(
        private readonly ClesVapid $cles,
        private readonly LoggerInterface $logger,
        private readonly ?ClientInterface $client = null,
    ) {
    }

    public function envoyer(array $abonnements, MessagePush $message): array
    {
        try {
            $client = new WebPush(['VAPID' => $this->cles->pourWebPush()], ['TTL' => self::TTL_SECONDES, 'urgency' => 'normal'], $this->client, logger: $this->logger);
            $charge = $message->enJson();
            foreach ($abonnements as $abonnement) {
                $client->queueNotification($this->abonnement($abonnement), $charge, ['topic' => $message->topic()]);
            }
            $rapports = [];
            foreach ($client->flush() as $rapport) {
                $rapports[] = $this->rapport($rapport);
            }

            return $rapports;
        } catch (ErreurPush $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ErreurPush('Envoi des notifications impossible : '.$e->getMessage(), 0, $e);
        }
    }

    private function abonnement(AbonnementPush $abonnement): Subscription
    {
        return new Subscription($abonnement->getEndpoint(), $abonnement->getP256dh(), $abonnement->getAuth(), self::CHIFFREMENT);
    }

    private function rapport(MessageSentReport $rapport): RapportPush
    {
        // La raison de la bibliothèque cite l'endpoint complet, qui est un secret : on compose la nôtre.
        $raison = $rapport->isSuccess() ? '' : RaisonEchecPush::depuis($rapport->getEndpoint(), $rapport->getResponse());

        return new RapportPush($rapport->getEndpoint(), $rapport->isSuccess(), $rapport->isSubscriptionExpired(), $raison);
    }
}
