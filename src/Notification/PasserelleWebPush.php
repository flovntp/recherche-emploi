<?php

declare(strict_types=1);

namespace App\Notification;

/** L'envoi réseau d'un message push vers des abonnements (minishlink/web-push en production, un double dans les tests). */
interface PasserelleWebPush
{
    /**
     * @param list<AbonnementPush> $abonnements
     *
     * @return list<RapportPush> un rapport par abonnement atteint ou tenté
     *
     * @throws ErreurPush clés VAPID absentes ou invalides
     */
    public function envoyer(array $abonnements, MessagePush $message): array;
}
