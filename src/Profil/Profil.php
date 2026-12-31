<?php

declare(strict_types=1);

namespace App\Profil;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Le profil de l'utilisateur (une seule ligne, id 1) : base de tous les CV et lettres générés. */
#[ORM\Entity]
#[ORM\Table(name: 'profil')]
class Profil
{
    public const ID_UNIQUE = 1;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $id = self::ID_UNIQUE;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $nomComplet = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $titre = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resume = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $competences = [];

    /** @var list<array{intitule: string, etablissement: string, annee: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $formations = [];

    /** @var list<array{langue: string, niveau: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $langues = [];

    /** @var list<array{libelle: string, url: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $liens = [];

    /** Chemin du CV déposé, relatif à DATA_DIR. */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $cvFichier = null;

    /** Texte extrait du CV déposé (source des extractions et des questions). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $cvTexte = null;

    /** @var Collection<int, Experience> */
    #[ORM\OneToMany(targetEntity: Experience::class, mappedBy: 'profil', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $experiences;

    /** @var Collection<int, QuestionProfil> */
    #[ORM\OneToMany(targetEntity: QuestionProfil::class, mappedBy: 'profil', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $questions;

    public function __construct()
    {
        $this->experiences = new ArrayCollection();
        $this->questions = new ArrayCollection();
    }

    /** Sans expérience ni résumé, il n'y a rien à mettre dans un CV. */
    public function sansMatierePourUnCv(): bool
    {
        return $this->experiences->isEmpty() && null === $this->resume;
    }

    public function getNomComplet(): ?string
    {
        return $this->nomComplet;
    }

    public function setNomComplet(?string $valeur): void
    {
        $this->nomComplet = Normalisation::chaine($valeur);
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(?string $valeur): void
    {
        $this->titre = Normalisation::chaine($valeur);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $valeur): void
    {
        $this->email = Normalisation::chaine($valeur);
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $valeur): void
    {
        $this->telephone = Normalisation::chaine($valeur);
    }

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function setVille(?string $valeur): void
    {
        $this->ville = Normalisation::chaine($valeur);
    }

    public function getResume(): ?string
    {
        return $this->resume;
    }

    public function setResume(?string $valeur): void
    {
        $this->resume = Normalisation::chaine($valeur);
    }

    /** @return list<string> */
    public function getCompetences(): array
    {
        return $this->competences;
    }

    /** @param list<string> $valeur */
    public function setCompetences(array $valeur): void
    {
        $this->competences = Normalisation::liste($valeur);
    }

    /** @return list<array{intitule: string, etablissement: string, annee: string}> */
    public function getFormations(): array
    {
        return $this->formations;
    }

    /** @param list<array<string, string>> $valeur */
    public function setFormations(array $valeur): void
    {
        $this->formations = Normalisation::enregistrements($valeur, ['intitule', 'etablissement', 'annee']);
    }

    /** @return list<array{langue: string, niveau: string}> */
    public function getLangues(): array
    {
        return $this->langues;
    }

    /** @param list<array<string, string>> $valeur */
    public function setLangues(array $valeur): void
    {
        $this->langues = Normalisation::enregistrements($valeur, ['langue', 'niveau']);
    }

    /** @return list<array{libelle: string, url: string}> */
    public function getLiens(): array
    {
        return $this->liens;
    }

    /** @param list<array<string, string>> $valeur */
    public function setLiens(array $valeur): void
    {
        $this->liens = Normalisation::enregistrements($valeur, ['libelle', 'url']);
    }

    public function getCvFichier(): ?string
    {
        return $this->cvFichier;
    }

    public function setCvFichier(?string $cheminRelatif): void
    {
        $this->cvFichier = $cheminRelatif;
    }

    public function getCvTexte(): ?string
    {
        return $this->cvTexte;
    }

    public function setCvTexte(?string $texte): void
    {
        $this->cvTexte = $texte;
    }

    /** @return Collection<int, Experience> */
    public function getExperiences(): Collection
    {
        return $this->experiences;
    }

    public function addExperience(Experience $experience): void
    {
        if (!$this->experiences->contains($experience)) {
            $this->experiences->add($experience);
            $experience->setProfil($this);
        }
    }

    public function removeExperience(Experience $experience): void
    {
        // Par Doctrine : SQLite n'applique pas « ON DELETE SET NULL », la question viserait une expérience disparue.
        foreach ($this->questions as $question) {
            $question->oublierExperience($experience);
        }
        $this->experiences->removeElement($experience);
    }

    /** @return Collection<int, QuestionProfil> */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    public function addQuestion(QuestionProfil $question): void
    {
        if (!$this->questions->contains($question)) {
            $this->questions->add($question);
            $question->setProfil($this);
        }
    }

    public function viderQuestions(): void
    {
        $this->questions->clear();
    }

    public function questionEnAttente(): ?QuestionProfil
    {
        foreach ($this->questions as $question) {
            if (QuestionProfil::EN_ATTENTE === $question->getStatut()) {
                return $question;
            }
        }

        return null;
    }

    public function nombreQuestionsEnAttente(): int
    {
        return $this->questions->filter(static fn (QuestionProfil $q): bool => QuestionProfil::EN_ATTENTE === $q->getStatut())->count();
    }

    /** Nombre total de questions posées lors du dernier import (le « M » de « Question N sur M »). */
    public function nombreQuestions(): int
    {
        return $this->questions->count();
    }

    /** Rang (à partir de 1) de la question en cours : les questions déjà traitées plus une (le « N » de « Question N sur M »). */
    public function numeroQuestionEnCours(): int
    {
        return $this->nombreQuestions() - $this->nombreQuestionsEnAttente() + 1;
    }

    /** Aucun CV analysé, aucun nom, aucune expérience : l'instance n'a pas encore de profil. */
    public function estVide(): bool
    {
        return null === $this->cvTexte && null === $this->nomComplet && $this->experiences->isEmpty();
    }
}
