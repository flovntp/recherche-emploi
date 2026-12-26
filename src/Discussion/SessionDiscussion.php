<?php

declare(strict_types=1);

namespace App\Discussion;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** La discussion en cours (une seule, un seul utilisateur) : identifiant de session de Claude, à reprendre avec --resume. */
#[ORM\Entity]
#[ORM\Table(name: 'discussion_session')]
class SessionDiscussion
{
    public const ID_UNIQUE = 1;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $id = self::ID_UNIQUE;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $sessionClaude = null;

    public function getSessionClaude(): ?string
    {
        return $this->sessionClaude;
    }

    public function setSessionClaude(?string $session): void
    {
        $this->sessionClaude = $session;
    }
}
