<?php

declare(strict_types=1);

namespace App\Assistant;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** État enregistré d'une étape de l'assistant (côté serveur : il suit l'utilisateur d'un appareil à l'autre). */
#[ORM\Entity]
#[ORM\Table(name: 'etape_assistant')]
class EtapeEnregistree
{
    public const DETAIL_MAX = 500;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $etape;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: StatutEtape::class)]
    private StatutEtape $statut;

    /** Message lisible (cause d'une erreur) ; jamais un secret. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $detail = null;

    /** @var array<string, string> messages d'erreur par élément de l'étape (ex. par source d'offres) ; jamais un secret */
    #[ORM\Column(type: Types::JSON)]
    private array $erreurs = [];

    #[ORM\Column(name: 'mis_a_jour_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $misAJourLe;

    /** @param array<string, string> $erreurs */
    public function __construct(EtapeAssistant $etape, StatutEtape $statut, ?string $detail, \DateTimeImmutable $le, array $erreurs = [])
    {
        $this->etape = $etape->value;
        $this->remplacer($statut, $detail, $le, $erreurs);
    }

    /** @return array<string, string> */
    public function getErreurs(): array
    {
        return $this->erreurs;
    }

    public function getStatut(): StatutEtape
    {
        return $this->statut;
    }

    public function getDetail(): ?string
    {
        return $this->detail;
    }

    /** @param array<string, string> $erreurs */
    public function remplacer(StatutEtape $statut, ?string $detail, \DateTimeImmutable $le, array $erreurs = []): void
    {
        $this->statut = $statut;
        $this->detail = null === $detail ? null : mb_substr($detail, 0, self::DETAIL_MAX);
        $this->erreurs = $erreurs;
        $this->misAJourLe = $le;
    }
}
