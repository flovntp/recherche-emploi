<?php

declare(strict_types=1);

namespace App\Evenement;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un événement emploi (salon, forum, job dating, réunion) que l'on peut suivre. */
#[ORM\Entity(repositoryClass: EvenementRepository::class)]
#[ORM\Table(name: 'evenement')]
#[ORM\UniqueConstraint(name: 'uniq_evenement_externe', columns: ['source', 'id_externe'])]
class Evenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 30)]
    private string $source;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $idExterne;

    #[ORM\Column(type: Types::STRING, length: 300)]
    private string $titre;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: TypeEvenement::class)]
    private TypeEvenement $type;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: Types::STRING, length: 300, nullable: true)]
    private ?string $lieu = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $suivi = false;

    public function __construct(EvenementBrut $brut)
    {
        $this->source = $brut->source;
        $this->idExterne = $brut->idExterne;
        $this->mettreAJour($brut);
    }

    /** Reprend les informations de la source ; le suivi choisi par l'utilisateur est conservé. */
    public function mettreAJour(EvenementBrut $brut): void
    {
        $this->titre = $brut->titre;
        $this->type = $brut->type;
        $this->date = $brut->date;
        $this->lieu = $brut->lieu;
        $this->url = $brut->url;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getIdExterne(): string
    {
        return $this->idExterne;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getType(): TypeEvenement
    {
        return $this->type;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function isSuivi(): bool
    {
        return $this->suivi;
    }

    public function setSuivi(bool $suivi): void
    {
        $this->suivi = $suivi;
    }
}
