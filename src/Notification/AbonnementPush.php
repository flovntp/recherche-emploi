<?php

declare(strict_types=1);

namespace App\Notification;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** L'abonnement push d'un appareil (iPhone, ordinateur…) : l'adresse du service push et les clés de chiffrement du message. */
#[ORM\Entity(repositoryClass: AbonnementPushRepository::class)]
#[ORM\Table(name: 'abonnement_push')]
#[ORM\UniqueConstraint(name: 'uniq_abonnement_push_endpoint', columns: ['endpoint'])]
class AbonnementPush
{
    public const ENDPOINT_LONGUEUR_MAX = 500;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: self::ENDPOINT_LONGUEUR_MAX)]
    private string $endpoint;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $p256dh;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $auth;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dernierSucces = null;

    public function __construct(string $endpoint, string $p256dh, string $auth, \DateTimeImmutable $creeLe)
    {
        $this->endpoint = $endpoint;
        $this->p256dh = $p256dh;
        $this->auth = $auth;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getP256dh(): string
    {
        return $this->p256dh;
    }

    public function getAuth(): string
    {
        return $this->auth;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getDernierSucces(): ?\DateTimeImmutable
    {
        return $this->dernierSucces;
    }

    /** Le navigateur a renouvelé ses clés pour le même endpoint. */
    public function changerCles(string $p256dh, string $auth): void
    {
        $this->p256dh = $p256dh;
        $this->auth = $auth;
    }

    public function noterSucces(\DateTimeImmutable $le): void
    {
        $this->dernierSucces = $le;
    }
}
