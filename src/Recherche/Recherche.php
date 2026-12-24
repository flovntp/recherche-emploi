<?php

declare(strict_types=1);

namespace App\Recherche;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Une recherche enregistrée : des intitulés de poste, et soit le full remote, soit une ville + un rayon. */
#[ORM\Entity(repositoryClass: RechercheRepository::class)]
#[ORM\Table(name: 'recherche')]
class Recherche
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\Count(min: 1, minMessage: 'Indiquez au moins un intitulé de poste.')]
    private array $intitules = [];

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $remote = true;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Range(min: 1, max: 500)]
    private ?int $rayonKm = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $active = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $derniereExecution = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $dernieresNouvelles = null;

    /** Message lisible si la dernière exécution a échoué sur une source. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $derniereErreur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return list<string> */
    public function getIntitules(): array
    {
        return $this->intitules;
    }

    /** @param list<string> $intitules */
    public function setIntitules(array $intitules): void
    {
        $propres = array_map(static fn (mixed $i): string => trim((string) $i), $intitules);
        $this->intitules = array_values(array_unique(array_filter($propres, static fn (string $i): bool => '' !== $i)));
    }

    public function isRemote(): bool
    {
        return $this->remote;
    }

    public function setRemote(bool $remote): void
    {
        $this->remote = $remote;
    }

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function setVille(?string $ville): void
    {
        $ville = null === $ville ? null : trim($ville);
        $this->ville = '' === $ville ? null : $ville;
    }

    public function getRayonKm(): ?int
    {
        return $this->rayonKm;
    }

    public function setRayonKm(?int $rayonKm): void
    {
        $this->rayonKm = $rayonKm;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getDerniereExecution(): ?\DateTimeImmutable
    {
        return $this->derniereExecution;
    }

    public function getDernieresNouvelles(): ?int
    {
        return $this->dernieresNouvelles;
    }

    public function getDerniereErreur(): ?string
    {
        return $this->derniereErreur;
    }

    public function titre(): string
    {
        return implode(' · ', $this->intitules);
    }

    public function noterExecution(\DateTimeImmutable $le, int $nouvelles, ?string $erreur): void
    {
        $this->derniereExecution = $le;
        $this->dernieresNouvelles = $nouvelles;
        $this->derniereErreur = $erreur;
    }
}
