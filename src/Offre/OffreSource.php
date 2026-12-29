<?php

declare(strict_types=1);

namespace App\Offre;

use App\Donnees\TexteBorne;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Le lien d'une offre vers une source : identifiant externe, adresse de l'annonce, suivi des absences. */
#[ORM\Entity]
#[ORM\Table(name: 'offre_source')]
#[ORM\UniqueConstraint(name: 'uniq_offre_source_externe', columns: ['source', 'id_externe'])]
#[ORM\Index(name: 'idx_offre_source_offre', columns: ['offre_id'])]
class OffreSource
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'liens')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Offre $offre;

    #[ORM\Column(type: Types::STRING, length: 30)]
    private string $source;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $idExterne;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $derniereVue;

    /** Nombre d'exécutions consécutives où la source ne renvoie plus cette offre. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $absences = 0;

    public function __construct(Offre $offre, string $source, string $idExterne, ?string $url, \DateTimeImmutable $vueLe)
    {
        $this->offre = $offre;
        $this->source = $source;
        $this->idExterne = $idExterne;
        $this->url = TexteBorne::adresse($url);
        $this->derniereVue = $vueLe;
    }

    public function getOffre(): Offre
    {
        return $this->offre;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getIdExterne(): string
    {
        return $this->idExterne;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getDerniereVue(): \DateTimeImmutable
    {
        return $this->derniereVue;
    }

    public function getAbsences(): int
    {
        return $this->absences;
    }

    public function marquerVue(\DateTimeImmutable $le, ?string $url): void
    {
        $this->derniereVue = $le;
        $this->absences = 0;
        $this->url = TexteBorne::adresse($url) ?? $this->url;
    }

    /** Lien d'une annonce collée : l'adresse suit la saisie, y compris quand elle est effacée. */
    public function corrigerUrl(?string $url): void
    {
        $this->url = TexteBorne::adresse($url);
    }

    public function ajouterAbsence(): void
    {
        ++$this->absences;
    }
}
