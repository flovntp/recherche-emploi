<?php

declare(strict_types=1);

namespace App\Notification;

use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;

/** Envoi réel par minishlink/web-push : message chiffré (aes128gcm) et signé avec les clés VAPID du coffre. */
final class PasserelleMinishlink implements PasserelleWebPush
{
    /** Un message qui n'a pas pu être remis dans ce délai (téléphone éteint) n'a plus d'intérêt. */
    private const TTL_SECONDES = 43200;
    private const CHIFFREMENT = 'aes128gcm';

    public function __construct(
        private readonly ClesVapid $cles,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function envoyer(array $abonnements, MessagePush $message): array
    {
        try {
            $client = new WebPush(['VAPID' => $this->cles->pourWebPush()], ['TTL' => self::TTL_SECONDES, 'urgency' => 'normal'], logger: $this->logger);
            $charge = $message->enJson();
            foreach ($abonnements as $abonnement) {
                $client->queueNotification($this->abonnement($abonnement), $charge, ['topic' => substr($message->tag, 0, 32)]);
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
        return new RapportPush($rapport->getEndpoint(), $rapport->isSuccess(), $rapport->isSubscriptionExpired(), $rapport->getReason());
    }
}
