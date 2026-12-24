<?php

declare(strict_types=1);

namespace App\Offre;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une offre d'emploi, fusionnée entre sources (un lien par source dans OffreSource). */
#[ORM\Entity(repositoryClass: OffreRepository::class)]
#[ORM\Table(name: 'offre')]
#[ORM\UniqueConstraint(name: 'uniq_offre_empreinte', columns: ['empreinte'])]
class Offre
{
    public const REMOTE = 'Full remote';
    public const DESCRIPTION_MAX = 600;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** Empreinte normalisée (entreprise + intitulé + ville) : sert à fusionner les doublons. */
    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $empreinte;

    #[ORM\Column(type: Types::STRING, length: 300)]
    private string $intitule;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $entreprise = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $lieu = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $remote = false;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $contrat = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publieeLe = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $salaireTexte = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $salaireMin = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $salaireMax = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $premiereVue;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $derniereVue;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $ecartee = false;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $expiree = false;

    /** Date d'expiration annoncée par la source, si elle en donne une. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expireLe = null;

    /** @var Collection<int, OffreSource> */
    #[ORM\OneToMany(targetEntity: OffreSource::class, mappedBy: 'offre', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $liens;

    public function __construct(string $empreinte, string $intitule, \DateTimeImmutable $vueLe)
    {
        $this->empreinte = $empreinte;
        $this->intitule = $intitule;
        $this->premiereVue = $vueLe;
        $this->derniereVue = $vueLe;
        $this->liens = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }

    public function getIntitule(): string
    {
        return $this->intitule;
    }

    public function getEntreprise(): ?string
    {
        return $this->entreprise;
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }

    /** « Full remote » ou le lieu ; vide si la source n'en donne pas. */
    public function getLieuAffiche(): ?string
    {
        return $this->remote ? self::REMOTE : $this->lieu;
    }

    public function isRemote(): bool
    {
        return $this->remote;
    }

    public function getContrat(): ?string
    {
        return $this->contrat;
    }

    public function getPublieeLe(): ?\DateTimeImmutable
    {
        return $this->publieeLe;
    }

    public function getSalaireTexte(): ?string
    {
        return $this->salaireTexte;
    }

    public function getSalaireMin(): ?int
    {
        return $this->salaireMin;
    }

    public function getSalaireMax(): ?int
    {
        return $this->salaireMax;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getPremiereVue(): \DateTimeImmutable
    {
        return $this->premiereVue;
    }

    public function getDerniereVue(): \DateTimeImmutable
    {
        return $this->derniereVue;
    }

    public function isEcartee(): bool
    {
        return $this->ecartee;
    }

    public function setEcartee(bool $ecartee): void
    {
        $this->ecartee = $ecartee;
    }

    public function isExpiree(): bool
    {
        return $this->expiree;
    }

    public function setExpiree(bool $expiree): void
    {
        $this->expiree = $expiree;
    }

    public function getExpireLe(): ?\DateTimeImmutable
    {
        return $this->expireLe;
    }

    /** @return Collection<int, OffreSource> */
    public function getLiens(): Collection
    {
        return $this->liens;
    }

    public function ajouterLien(OffreSource $lien): void
    {
        $this->liens->add($lien);
    }

    public function trouverLien(string $source, string $idExterne): ?OffreSource
    {
        foreach ($this->liens as $lien) {
            if ($lien->getSource() === $source && $lien->getIdExterne() === $idExterne) {
                return $lien;
            }
        }

        return null;
    }

    /** Complète les champs vides avec ce que dit une autre source ; ne remplace jamais une valeur connue. */
    public function completerAvec(OffreBrute $brute): void
    {
        $this->entreprise ??= $brute->entreprise;
        $this->lieu ??= $brute->lieu;
        $this->remote = $this->remote || $brute->remote;
        $this->contrat ??= $brute->contrat;
        $this->publieeLe ??= $brute->publieeLe;
        $this->expireLe ??= $brute->expireLe;
        $this->description ??= self::raccourcir($brute->description);
        if (null === $this->salaireTexte && null === $this->salaireMin && null === $this->salaireMax) {
            $this->salaireTexte = $brute->salaireTexte;
            $this->salaireMin = $brute->salaireMin;
            $this->salaireMax = $brute->salaireMax;
        }
    }

    /** Date d'expiration dépassée, ou plus aucune source ne la renvoie depuis au moins $absencesMax exécutions. */
    public function devraitExpirer(int $absencesMax, \DateTimeImmutable $maintenant): bool
    {
        if (null !== $this->expireLe && $this->expireLe < $maintenant) {
            return true;
        }
        foreach ($this->liens as $lien) {
            if ($lien->getAbsences() < $absencesMax) {
                return false;
            }
        }

        return !$this->liens->isEmpty();
    }

    private static function raccourcir(?string $texte): ?string
    {
        if (null === $texte || mb_strlen($texte) <= self::DESCRIPTION_MAX) {
            return $texte;
        }

        return rtrim(mb_substr($texte, 0, self::DESCRIPTION_MAX - 1)).'…';
    }

    /** Renvoyée par une source : elle n'est plus « expirée », sauf si sa date d'expiration est dépassée. */
    public function marquerVue(\DateTimeImmutable $le): void
    {
        $this->derniereVue = $le;
        $this->expiree = null !== $this->expireLe && $this->expireLe < $le;
    }
}
