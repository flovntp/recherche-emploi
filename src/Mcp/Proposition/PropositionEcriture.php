<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ce qu'un outil MCP d'écriture a déposé : rien n'est modifié tant que l'appli n'a pas appliqué la proposition.
 * Les éléments (écritures cochables) gardent leurs valeurs actuelles et nouvelles, pour l'écran de confirmation.
 */
#[ORM\Entity(repositoryClass: PropositionRepository::class)]
#[ORM\Table(name: 'proposition_ecriture')]
#[ORM\Index(name: 'idx_proposition_etat', columns: ['etat'])]
class PropositionEcriture
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 40, enumType: TypeProposition::class)]
    private TypeProposition $type;

    /** @var list<array{action: string, titre: string, donnees: array<string, mixed>, changements: list<array{champ: string, avant: ?string, apres: ?string}>, etat: string, message: ?string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $elements;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: EtatProposition::class)]
    private EtatProposition $etat = EtatProposition::EnAttente;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $traiteLe = null;

    /** D'où vient la proposition (mcp-stdio ; mcp-http sur d'anciennes lignes). */
    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $origine;

    /** @param list<ElementProposition> $elements */
    public function __construct(TypeProposition $type, array $elements, string $origine, \DateTimeImmutable $creeLe)
    {
        $this->type = $type;
        $this->elements = array_map(static fn (ElementProposition $e): array => $e->enregistrable(), $elements);
        $this->origine = $origine;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): TypeProposition
    {
        return $this->type;
    }

    public function getEtat(): EtatProposition
    {
        return $this->etat;
    }

    public function enAttente(): bool
    {
        return EtatProposition::EnAttente === $this->etat;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getTraiteLe(): ?\DateTimeImmutable
    {
        return $this->traiteLe;
    }

    public function getOrigine(): string
    {
        return $this->origine;
    }

    /** @return list<array{action: string, titre: string, donnees: array<string, mixed>, changements: list<array{champ: string, avant: ?string, apres: ?string}>, etat: string, message: ?string}> */
    public function getElements(): array
    {
        return $this->elements;
    }

    public function noterElement(int $position, EtatElement $etat, ?string $message): void
    {
        $elements = $this->elements;
        $elements[$position]['etat'] = $etat->value;
        $elements[$position]['message'] = $message;
        $this->elements = $elements;
    }
}
