<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un métier visé (ex. « Architecte IA ») : porte le CV de base, puis les variantes par offre. */
#[ORM\Entity(repositoryClass: MetierRepository::class)]
#[ORM\Table(name: 'metier')]
#[ORM\UniqueConstraint(name: 'uniq_metier_slug', columns: ['slug'])]
class Metier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $libelle;

    /** Dossier du métier sous DATA_DIR/cv/ (ASCII, tirets). */
    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $slug;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    /** @var array<string, mixed>|null contenu du CV de base ; null tant que la génération n'a pas abouti */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $contenu = null;

    /** Chemin relatif à DATA_DIR du PDF du CV de base. */
    #[ORM\Column(type: Types::STRING, length: 300, nullable: true)]
    private ?string $cvFichier = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $majLe = null;

    /** @var Collection<int, VarianteCv> */
    #[ORM\OneToMany(targetEntity: VarianteCv::class, mappedBy: 'metier', cascade: ['remove'])]
    #[ORM\OrderBy(['creeLe' => 'DESC'])]
    private Collection $variantes;

    public function __construct(string $libelle, string $slug, \DateTimeImmutable $creeLe)
    {
        $this->libelle = $libelle;
        $this->slug = $slug;
        $this->creeLe = $creeLe;
        $this->variantes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getContenu(): ?ContenuCv
    {
        return null === $this->contenu ? null : ContenuCv::depuisTableau($this->contenu);
    }

    public function getCvFichier(): ?string
    {
        return $this->cvFichier;
    }

    public function getMajLe(): ?\DateTimeImmutable
    {
        return $this->majLe;
    }

    public function aUnCvDeBase(): bool
    {
        return null !== $this->contenu && null !== $this->cvFichier;
    }

    public function definirBase(ContenuCv $contenu, string $cheminRelatif, \DateTimeImmutable $le): void
    {
        $this->contenu = $contenu->versTableau();
        $this->cvFichier = $cheminRelatif;
        $this->majLe = $le;
    }

    /** @return Collection<int, VarianteCv> */
    public function getVariantes(): Collection
    {
        return $this->variantes;
    }
}
