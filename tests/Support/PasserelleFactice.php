<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Notification\AbonnementPush;
use App\Notification\MessagePush;
use App\Notification\PasserelleWebPush;
use App\Notification\RapportPush;

/** Passerelle push simulée : aucun appel réseau, garde les messages envoyés ; un endpoint peut « répondre » 410 ou échouer. */
final class PasserelleFactice implements PasserelleWebPush
{
    /** @var list<MessagePush> */
    public array $messages = [];

    /** @param array<string, 'expire'|'echec'> $sorts le sort de certains endpoints ; les autres réussissent */
    public function __construct(private readonly array $sorts = [])
    {
    }

    public function envoyer(array $abonnements, MessagePush $message): array
    {
        $this->messages[] = $message;

        return array_map(fn (AbonnementPush $a): RapportPush => match ($this->sorts[$a->getEndpoint()] ?? 'ok') {
            'expire' => new RapportPush($a->getEndpoint(), false, true, 'Gone (410)'),
            'echec' => new RapportPush($a->getEndpoint(), false, false, 'Service indisponible (503)'),
            default => new RapportPush($a->getEndpoint(), true),
        }, $abonnements);
    }
}
