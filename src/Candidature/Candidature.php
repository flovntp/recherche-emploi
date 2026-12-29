<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une candidature suivie. Une seule par offre (la contrainte d'unicité ignore les candidatures sans offre). */
#[ORM\Entity(repositoryClass: CandidatureRepository::class)]
#[ORM\Table(name: 'candidature')]
#[ORM\UniqueConstraint(name: 'uniq_candidature_offre', columns: ['offre_id'])]
#[ORM\Index(name: 'idx_candidature_statut', columns: ['statut'])]
#[ORM\Index(name: 'idx_candidature_variante', columns: ['variante_id'])]
class Candidature
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $entreprise;

    #[ORM\Column(type: Types::STRING, length: 300)]
    private string $intitule;

    #[ORM\Column(type: Types::STRING, length: 500, nullable: true)]
    private ?string $lien = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $source = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateEnvoi = null;

    #[ORM\Column(type: Types::STRING, length: 30, enumType: StatutCandidature::class)]
    private StatutCandidature $statut;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $relancePrevue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateEntretien = null;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $contact = null;

    /** Ville, « Full remote »… */
    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $localisation = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $remunerationMensuelle = null;

    /** Nom du fichier de CV envoyé, quand il n'y a pas de variante liée. */
    #[ORM\Column(type: Types::STRING, length: 300, nullable: true)]
    private ?string $cvFichier = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Offre $offre = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?VarianteCv $variante = null;

    /** @var Collection<int, Echange> */
    #[ORM\OneToMany(targetEntity: Echange::class, mappedBy: 'candidature', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['survenuLe' => 'DESC', 'id' => 'DESC'])]
    private Collection $echanges;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $majLe;

    public function __construct(string $entreprise, string $intitule, StatutCandidature $statut, \DateTimeImmutable $creeLe)
    {
        $this->entreprise = $entreprise;
        $this->intitule = $intitule;
        $this->statut = $statut;
        $this->creeLe = $creeLe;
        $this->majLe = $creeLe;
        $this->echanges = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntreprise(): string
    {
        return $this->entreprise;
    }

    public function getIntitule(): string
    {
        return $this->intitule;
    }

    public function getLien(): ?string
    {
        return $this->lien;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function getDateEnvoi(): ?\DateTimeImmutable
    {
        return $this->dateEnvoi;
    }

    public function getStatut(): StatutCandidature
    {
        return $this->statut;
    }

    public function getRelancePrevue(): ?\DateTimeImmutable
    {
        return $this->relancePrevue;
    }

    public function getDateEntretien(): ?\DateTimeImmutable
    {
        return $this->dateEntretien;
    }

    public function getContact(): ?string
    {
        return $this->contact;
    }

    public function getLocalisation(): ?string
    {
        return $this->localisation;
    }

    public function getRemunerationMensuelle(): ?int
    {
        return $this->remunerationMensuelle;
    }

    public function getCvFichier(): ?string
    {
        return $this->cvFichier;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getOffre(): ?Offre
    {
        return $this->offre;
    }

    /** Entreprise, intitulé, lien, source et lieu viennent d'une offre de la veille ; ceux d'une annonce collée se corrigent. */
    public function champsVerrouilles(): bool
    {
        return null !== $this->offre && !$this->offre->estAjouteeALaMain();
    }

    public function getVariante(): ?VarianteCv
    {
        return $this->variante;
    }

    /** Nom du CV envoyé : celui de la variante liée, sinon le nom saisi. */
    public function getNomCv(): ?string
    {
        $fichier = null === $this->variante ? $this->cvFichier : $this->variante->getCvFichier();

        return null === $fichier || '' === $fichier ? null : basename($fichier);
    }

    /** @return Collection<int, Echange> du plus récent au plus ancien */
    public function getEchanges(): Collection
    {
        return $this->echanges;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getMajLe(): \DateTimeImmutable
    {
        return $this->majLe;
    }

    /** Remplace les champs saisis ; le statut, la relance et l'historique passent par MiseAJourCandidature. */
    public function decrire(DonneesCandidature $d): void
    {
        $this->entreprise = (string) $d->entreprise;
        $this->intitule = (string) $d->intitule;
        $this->lien = $d->lien;
        $this->source = $d->source;
        $this->dateEnvoi = $d->dateEnvoi;
        $this->dateEntretien = $d->dateEntretien;
        $this->contact = $d->contact;
        $this->localisation = $d->localisation;
        $this->remunerationMensuelle = $d->remunerationMensuelle;
        $this->cvFichier = $d->cvFichier;
        $this->notes = $d->notes;
    }

    public function definirStatut(StatutCandidature $statut): void
    {
        $this->statut = $statut;
    }

    public function definirRelance(?\DateTimeImmutable $relance): void
    {
        $this->relancePrevue = $relance;
    }

    public function lierOffre(?Offre $offre, ?VarianteCv $variante): void
    {
        $this->offre = $offre;
        $this->variante = $variante;
    }

    public function ajouterEchange(string $texte, \DateTimeImmutable $le): void
    {
        $this->echanges->add(new Echange($this, $texte, $le));
        $this->majLe = $le;
    }

    public function toucher(\DateTimeImmutable $le): void
    {
        $this->majLe = $le;
    }

    /** Relance à faire d'ici dimanche : prévue au plus tard à la fin de la semaine en cours (en retard comprise). */
    public function relanceDue(\DateTimeImmutable $maintenant): bool
    {
        if (null === $this->relancePrevue || !$this->statut->relancable()) {
            return false;
        }
        $finDeSemaine = $maintenant->modify('sunday this week')->format('Y-m-d');

        return $this->relancePrevue->format('Y-m-d') <= $finDeSemaine;
    }

    /** Classe CSS de la ligne : jaune (relance) avant vert (entretien, offre) et rouge (refus). */
    public function classeLigne(\DateTimeImmutable $maintenant): string
    {
        $couleur = $this->relanceDue($maintenant) ? 'jaune' : $this->statut->couleur();

        return in_array($couleur, ['vert', 'rouge', 'jaune'], true) ? 'ligne-'.$couleur : '';
    }
}
