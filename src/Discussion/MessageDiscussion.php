<?php

declare(strict_types=1);

namespace App\Discussion;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une ligne du fil de discussion, conservée en base. Le texte a toujours été passé par le masquage des secrets. */
#[ORM\Entity]
#[ORM\Table(name: 'discussion_message')]
#[ORM\Index(name: 'idx_discussion_message_conversation', columns: ['conversation_id'])]
class MessageDiscussion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SessionDiscussion $conversation = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: RoleMessage::class)]
    private RoleMessage $role;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    /** Numéro de la PropositionEcriture affichée (rôle « proposition »). Pas de clé étrangère : une proposition reste lisible seule. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $propositionId;

    public function __construct(RoleMessage $role, string $texte, \DateTimeImmutable $creeLe, ?int $propositionId = null)
    {
        $this->role = $role;
        $this->texte = $texte;
        $this->creeLe = $creeLe;
        $this->propositionId = $propositionId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function ranger(SessionDiscussion $conversation): void
    {
        $this->conversation = $conversation;
    }

    public function getRole(): RoleMessage
    {
        return $this->role;
    }

    public function getTexte(): string
    {
        return $this->texte;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getPropositionId(): ?int
    {
        return $this->propositionId;
    }
}
