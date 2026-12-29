<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Offre\Offre;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Le CV adapté et la lettre d'un métier pour une offre. Une seule variante par couple (métier, offre). */
#[ORM\Entity(repositoryClass: VarianteRepository::class)]
#[ORM\Table(name: 'variante_cv')]
#[ORM\UniqueConstraint(name: 'uniq_variante_metier_offre', columns: ['metier_id', 'offre_id'])]
#[ORM\Index(name: 'idx_variante_offre', columns: ['offre_id'])]
class VarianteCv
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'variantes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Metier $metier;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Offre $offre;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $contenu = [];

    #[ORM\Column(type: Types::TEXT)]
    private string $lettre = '';

    /** Lettre modifiée à la main depuis sa dernière rédaction par l'IA : la remplacer se confirme. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $lettreRetouchee = false;

    /** Langue de l'annonce, telle que l'IA l'a reconnue (ex. « français », « English »). */
    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $langue = null;

    /** Instructions libres du candidat pour la dernière génération. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructions = null;

    #[ORM\Column(type: Types::STRING, length: 300)]
    private string $cvFichier = '';

    #[ORM\Column(type: Types::STRING, length: 300)]
    private string $lettreFichier = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(Metier $metier, Offre $offre, \DateTimeImmutable $creeLe)
    {
        $this->metier = $metier;
        $this->offre = $offre;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMetier(): Metier
    {
        return $this->metier;
    }

    public function getOffre(): Offre
    {
        return $this->offre;
    }

    public function getContenu(): ContenuCv
    {
        return ContenuCv::depuisTableau($this->contenu);
    }

    public function getLettre(): string
    {
        return $this->lettre;
    }

    public function lettreRetouchee(): bool
    {
        return $this->lettreRetouchee;
    }

    public function getLangue(): ?string
    {
        return $this->langue;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function definirInstructions(string $instructions): void
    {
        $this->instructions = '' === $instructions ? null : $instructions;
    }

    /** @return array<string, string> intitulés des rubriques, dans la langue de l'annonce */
    public function getLibelles(): array
    {
        return LibellesCv::pour($this->langue);
    }

    public function getCvFichier(): string
    {
        return $this->cvFichier;
    }

    public function getLettreFichier(): string
    {
        return $this->lettreFichier;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    /** Remplace tout le contenu : à la génération, et de nouveau si on postule encore avec le même métier. */
    public function remplacer(ContenuCv $contenu, string $lettre, ?string $langue, \DateTimeImmutable $le): void
    {
        $this->remplacerContenu($contenu, $langue, $le);
        $this->remplacerLettre($lettre, $le);
    }

    /** Remplace le CV adapté seul ; la lettre ne bouge pas. */
    public function remplacerContenu(ContenuCv $contenu, ?string $langue, \DateTimeImmutable $le): void
    {
        $this->contenu = $contenu->versTableau();
        $this->langue = $langue;
        $this->creeLe = $le;
    }

    /** Remplace la lettre par une rédaction de l'IA : elle n'est plus considérée comme retouchée. */
    public function remplacerLettre(string $lettre, \DateTimeImmutable $le): void
    {
        $this->lettre = $lettre;
        $this->lettreRetouchee = false;
        $this->creeLe = $le;
    }

    public function definirFichiers(string $cv, string $lettre): void
    {
        $this->cvFichier = $cv;
        $this->lettreFichier = $lettre;
    }

    /** Retouche à la main : la lettre n'est marquée que si le texte change. */
    public function definirLettre(string $lettre): void
    {
        if ($lettre === $this->lettre) {
            return;
        }
        $this->lettre = $lettre;
        $this->lettreRetouchee = true;
    }
}
