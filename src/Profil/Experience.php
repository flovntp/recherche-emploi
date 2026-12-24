<?php

declare(strict_types=1);

namespace App\Profil;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'profil_experience')]
class Experience
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'experiences')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $profil = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $poste = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $entreprise = null;

    /** Date de début, au format libre (ex. « 2021-03 » ou « mars 2021 »). */
    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $debut = null;

    /** Date de fin ; vide si le poste est en cours. */
    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $fin = null;

    /** Périmètre : équipe, budget, contexte, responsabilités. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $perimetre = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $resultats = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $technologies = [];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProfil(): ?Profil
    {
        return $this->profil;
    }

    public function setProfil(?Profil $profil): void
    {
        $this->profil = $profil;
    }

    public function getPoste(): ?string
    {
        return $this->poste;
    }

    public function setPoste(?string $poste): void
    {
        $this->poste = Normalisation::chaine($poste);
    }

    public function getEntreprise(): ?string
    {
        return $this->entreprise;
    }

    public function setEntreprise(?string $entreprise): void
    {
        $this->entreprise = Normalisation::chaine($entreprise);
    }

    public function getDebut(): ?string
    {
        return $this->debut;
    }

    public function setDebut(?string $debut): void
    {
        $this->debut = Normalisation::chaine($debut);
    }

    public function getFin(): ?string
    {
        return $this->fin;
    }

    public function setFin(?string $fin): void
    {
        $this->fin = Normalisation::chaine($fin);
    }

    public function getPerimetre(): ?string
    {
        return $this->perimetre;
    }

    public function setPerimetre(?string $perimetre): void
    {
        $this->perimetre = Normalisation::chaine($perimetre);
    }

    /** @return list<string> */
    public function getResultats(): array
    {
        return $this->resultats;
    }

    /** @param list<string> $resultats */
    public function setResultats(array $resultats): void
    {
        $this->resultats = Normalisation::liste($resultats);
    }

    /** @return list<string> */
    public function getTechnologies(): array
    {
        return $this->technologies;
    }

    /** @param list<string> $technologies */
    public function setTechnologies(array $technologies): void
    {
        $this->technologies = Normalisation::liste($technologies);
    }

    public function libelle(): string
    {
        return trim(sprintf('%s — %s', $this->poste ?? 'Poste', $this->entreprise ?? ''), ' —');
    }
}
