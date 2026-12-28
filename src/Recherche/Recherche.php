<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Profil\Normalisation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Une recherche enregistrée : des intitulés de poste, et soit le full remote, soit une ville + un rayon. */
#[ORM\Entity(repositoryClass: RechercheRepository::class)]
#[ORM\Table(name: 'recherche')]
class Recherche
{
    /** Ligne, virgule, point-virgule, ou le mot « ou » / « or » isolé. La barre oblique reste dans l'intitulé (H/F, C/C++). */
    private const SEPARATEURS_INTITULES = '/[\r\n,;]+(?:\s*(?:ou|or)\s)?|\s+(?:ou|or)\s+/iu';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** Nom donné par l'utilisateur ; vide : il se déduit des intitulés (voir titre()). */
    #[ORM\Column(type: Types::STRING, length: 200, options: ['default' => ''])]
    #[Assert\Length(max: 200)]
    private string $titre = '';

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

    /** Salaire annuel brut minimum, en euros. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $salaireMin = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $salaireMax = null;

    /** Une offre qui n'indique aucun salaire passe-t-elle quand même les filtres de salaire ? */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $inclureSansSalaire = true;

    /** Score de concordance (0 à 100) sous lequel une offre n'est ni notifiée ni, si masquerSousSeuil, affichée. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Range(min: 0, max: 100)]
    private ?int $seuilConcordance = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $masquerSousSeuil = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $notifier = true;

    /** Dernier passage de la veille planifiée sur cette recherche (les exécutions manuelles ne le changent pas). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dernierPassage = null;

    /** @var Collection<int, RechercheOffre> les offres déjà vues par cette recherche (supprimées avec elle) */
    #[ORM\OneToMany(targetEntity: RechercheOffre::class, mappedBy: 'recherche', cascade: ['remove'], fetch: 'EXTRA_LAZY')]
    private Collection $liensOffres;

    public function __construct()
    {
        $this->liensOffres = new ArrayCollection();
    }

    #[Assert\Callback]
    public function verifierFourchetteSalaire(ExecutionContextInterface $contexte): void
    {
        if (null !== $this->salaireMin && null !== $this->salaireMax && $this->salaireMin > $this->salaireMax) {
            $contexte->buildViolation('Le salaire minimum dépasse le maximum.')->atPath('salaireMax')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return list<string> */
    public function getIntitules(): array
    {
        return $this->intitules;
    }

    /**
     * Plusieurs postes tapés dans un même texte (« dev PHP, dev Symfony ou PHP developer ») donnent autant d'intitulés
     * de cette recherche, cherchés en « ou » ; vides et doublons retirés.
     *
     * @param list<string> $intitules
     */
    public function setIntitules(array $intitules): void
    {
        $this->intitules = Normalisation::liste(implode("\n", $intitules), self::SEPARATEURS_INTITULES);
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

    /** Le nom donné à la recherche, sinon ses intitulés reliés par « · » : jamais vide pour une recherche valide. */
    public function titre(): string
    {
        return '' !== $this->titre ? $this->titre : implode(' · ', $this->intitules);
    }

    public function setTitre(string $titre): void
    {
        $this->titre = mb_substr(trim($titre), 0, 200);
    }

    /** Les intitulés reliés par « ou » : une seule requête pour les sources qui comprennent le langage naturel. */
    public function intitulesOu(): string
    {
        return implode(' ou ', $this->intitules);
    }

    public function getSalaireMin(): ?int
    {
        return $this->salaireMin;
    }

    public function setSalaireMin(?int $salaireMin): void
    {
        $this->salaireMin = $salaireMin;
    }

    public function getSalaireMax(): ?int
    {
        return $this->salaireMax;
    }

    public function setSalaireMax(?int $salaireMax): void
    {
        $this->salaireMax = $salaireMax;
    }

    public function isInclureSansSalaire(): bool
    {
        return $this->inclureSansSalaire;
    }

    public function setInclureSansSalaire(bool $inclureSansSalaire): void
    {
        $this->inclureSansSalaire = $inclureSansSalaire;
    }

    public function getSeuilConcordance(): ?int
    {
        return $this->seuilConcordance;
    }

    public function setSeuilConcordance(?int $seuilConcordance): void
    {
        $this->seuilConcordance = $seuilConcordance;
    }

    public function isMasquerSousSeuil(): bool
    {
        return $this->masquerSousSeuil;
    }

    public function setMasquerSousSeuil(bool $masquerSousSeuil): void
    {
        $this->masquerSousSeuil = $masquerSousSeuil;
    }

    public function isNotifier(): bool
    {
        return $this->notifier;
    }

    public function setNotifier(bool $notifier): void
    {
        $this->notifier = $notifier;
    }

    public function getDernierPassage(): ?\DateTimeImmutable
    {
        return $this->dernierPassage;
    }

    public function noterPassage(\DateTimeImmutable $le): void
    {
        $this->dernierPassage = $le;
    }

    public function noterExecution(\DateTimeImmutable $le, int $nouvelles, ?string $erreur): void
    {
        $this->derniereExecution = $le;
        $this->dernieresNouvelles = $nouvelles;
        $this->derniereErreur = $erreur;
    }
}
