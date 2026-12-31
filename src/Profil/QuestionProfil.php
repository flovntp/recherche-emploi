<?php

declare(strict_types=1);

namespace App\Profil;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une question ciblée posée à l'utilisateur sur un point ambigu ou manquant de son profil. */
#[ORM\Entity]
#[ORM\Table(name: 'profil_question')]
class QuestionProfil
{
    public const EN_ATTENTE = 'en_attente';
    public const REPONDUE = 'repondue';
    public const PASSEE = 'passee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'questions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $profil = null;

    /** Expérience concernée ; vide si la question porte sur le profil en général. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Experience $experience = null;

    /** Champ visé (dates, perimetre, resultats, technologies, resume…). */
    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $champ;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $statut = self::EN_ATTENTE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reponse = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $position = 0;

    public function __construct(string $texte, string $champ, ?Experience $experience = null, int $position = 0)
    {
        $this->texte = $texte;
        $this->champ = $champ;
        $this->experience = $experience;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setProfil(?Profil $profil): void
    {
        $this->profil = $profil;
    }

    public function getExperience(): ?Experience
    {
        return $this->experience;
    }

    /** L'expérience est retirée du profil : si la question portait sur elle, elle devient générale. */
    public function oublierExperience(Experience $experience): void
    {
        if ($this->experience === $experience) {
            $this->experience = null;
        }
    }

    public function getChamp(): string
    {
        return $this->champ;
    }

    public function getTexte(): string
    {
        return $this->texte;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function marquerRepondue(string $reponse): void
    {
        $this->statut = self::REPONDUE;
        $this->reponse = $reponse;
    }

    public function marquerPassee(): void
    {
        $this->statut = self::PASSEE;
    }
}
