<?php

declare(strict_types=1);

namespace App\Offre;

use App\Donnees\TexteBorne;
use App\Offre\Source\TexteSalaire;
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
    public const TEXTE_COMPLET_MAX = 8000;
    /** Une annonce collée est gardée entière : c'est aussi la limite de saisie. */
    public const TEXTE_AJOUT_MAX = 20000;
    /** Source du lien d'une annonce collée par l'utilisateur, et non trouvée par la veille. */
    public const SOURCE_AJOUT = 'ajout';
    /** Longueurs des colonnes de texte : ce qui vient d'une source y est ramené (voir TexteBorne). */
    public const INTITULE_MAX = 300;
    public const ENTREPRISE_MAX = 200;
    public const LIEU_MAX = 200;
    public const CONTRAT_MAX = 100;
    public const SALAIRE_TEXTE_MAX = 200;
    /** Plus grand INTEGER de PostgreSQL. */
    public const MONTANT_MAX = 2_147_483_647;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** Empreinte normalisée (entreprise + intitulé + ville) : sert à fusionner les doublons. */
    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $empreinte;

    #[ORM\Column(type: Types::STRING, length: self::INTITULE_MAX)]
    private string $intitule;

    #[ORM\Column(type: Types::STRING, length: self::ENTREPRISE_MAX, nullable: true)]
    private ?string $entreprise = null;

    #[ORM\Column(type: Types::STRING, length: self::LIEU_MAX, nullable: true)]
    private ?string $lieu = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $remote = false;

    #[ORM\Column(type: Types::STRING, length: self::CONTRAT_MAX, nullable: true)]
    private ?string $contrat = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publieeLe = null;

    #[ORM\Column(type: Types::STRING, length: self::SALAIRE_TEXTE_MAX, nullable: true)]
    private ?string $salaireTexte = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $salaireMin = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $salaireMax = null;

    /** Devise de salaireMin et salaireMax (code ISO 4217) ; null : inconnue, comptée comme des euros. */
    #[ORM\Column(name: 'salaire_devise', type: Types::STRING, length: 3, nullable: true)]
    private ?string $salaireDevise = null;

    /** « source:idExterne » du lien qui a donné le salaire, seul autorisé à le mettre à jour. */
    #[ORM\Column(name: 'salaire_origine', type: Types::STRING, length: 231, nullable: true)]
    private ?string $salaireOrigine = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** Texte entier de l'annonce, pour l'IA : jamais renvoyé par MCP, affiché seulement dans le formulaire d'une annonce collée. */
    #[ORM\Column(name: 'texte_complet', type: Types::TEXT, nullable: true)]
    private ?string $texteComplet = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $premiereVue;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $derniereVue;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $ecartee = false;

    /** Mise en favori à cette date (l'ordre de la page Favoris) ; null : pas en favori. */
    #[ORM\Column(name: 'favori_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $favoriLe = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $expiree = false;

    /** Date d'expiration annoncée par la source, si elle en donne une. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expireLe = null;

    /** @var Collection<int, OffreSource> */
    #[ORM\OneToMany(targetEntity: OffreSource::class, mappedBy: 'offre', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $liens;

    public function __construct(string $empreinte, string $intitule, \DateTimeImmutable $vueLe)
    {
        $this->empreinte = $empreinte;
        $this->intitule = self::borneIntitule($intitule);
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

    public function getSalaireDevise(): ?string
    {
        return $this->salaireDevise;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTexteComplet(): ?string
    {
        return $this->texteComplet;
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

    /** Écarter une offre la retire des favoris : elle ne peut pas être les deux. */
    public function setEcartee(bool $ecartee): void
    {
        $this->ecartee = $ecartee;
        if ($ecartee) {
            $this->favoriLe = null;
        }
    }

    public function isFavori(): bool
    {
        return null !== $this->favoriLe;
    }

    /** Une offre écartée mise en favori revient dans la liste. Déjà en favori : sa date, donc sa place, ne change pas. */
    public function mettreEnFavori(\DateTimeImmutable $le): void
    {
        $this->favoriLe ??= $le;
        $this->ecartee = false;
    }

    public function retirerDesFavoris(): void
    {
        $this->favoriLe = null;
    }

    public function isExpiree(): bool
    {
        return $this->expiree;
    }

    /** @param \DateTimeImmutable|null $reference fin de la visite précédente (SuiviVisites) ; null : première visite, tout est nouveau */
    public function estNouvelle(?\DateTimeImmutable $reference): bool
    {
        return !$this->expiree && (null === $reference || $this->premiereVue > $reference);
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

    /**
     * Un seul lien par source, celui vu le plus récemment : une même source peut renvoyer la même offre plusieurs fois.
     * Les autres restent en base pour reconnaître l'offre ; seuls les liens avec adresse comptent.
     *
     * @return list<OffreSource>
     */
    public function liensAffiches(): array
    {
        $parSource = [];
        foreach ($this->liens as $lien) {
            if (null === $lien->getUrl() || '' === $lien->getUrl()) {
                continue;
            }
            $retenu = $parSource[$lien->getSource()] ?? null;
            if (null === $retenu || $lien->getDerniereVue() > $retenu->getDerniereVue()) {
                $parSource[$lien->getSource()] = $lien;
            }
        }

        return array_values($parSource);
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

    /** Vient seulement d'une annonce collée : aucune source de la veille ne l'a trouvée. */
    public function estAjouteeALaMain(): bool
    {
        return !$this->liens->isEmpty() && $this->liensDeVeille()->isEmpty();
    }

    /**
     * Reprend ce que l'utilisateur a saisi, pour une offre ajoutée à la main seulement. L'empreinte ne change pas ;
     * un texte d'annonce, un contrat ou un salaire vide garde l'ancien.
     */
    public function corrigerAjout(OffreBrute $saisie): void
    {
        if (!$this->estAjouteeALaMain()) {
            throw new \LogicException('Une offre de la veille ne se corrige pas à la main.');
        }
        $this->intitule = self::borneIntitule($saisie->intitule);
        $this->entreprise = TexteBorne::raccourcir($saisie->entreprise, self::ENTREPRISE_MAX);
        $this->lieu = TexteBorne::raccourcir($saisie->lieu, self::LIEU_MAX);
        $this->remote = $saisie->remote;
        $this->contrat = TexteBorne::raccourcir($saisie->contrat, self::CONTRAT_MAX) ?? $this->contrat;
        $this->salaireTexte = TexteBorne::raccourcir($saisie->salaireTexte, self::SALAIRE_TEXTE_MAX) ?? $this->salaireTexte;
        foreach ($this->liens as $lien) {
            $lien->corrigerUrl($saisie->url);
        }
        if ('' !== trim((string) $saisie->texteComplet)) {
            $this->texteComplet = TexteBorne::raccourcir($saisie->texteComplet, self::TEXTE_AJOUT_MAX);
            $this->description = TexteBorne::raccourcir($saisie->description, self::DESCRIPTION_MAX);
        }
    }

    /** @return Collection<int, OffreSource> */
    private function liensDeVeille(): Collection
    {
        return $this->liens->filter(static fn (OffreSource $lien): bool => self::SOURCE_AJOUT !== $lien->getSource());
    }

    /** Complète les champs vides avec ce que dit une source ; seul le salaire peut être mis à jour (voir recevoirSalaire). */
    public function completerAvec(OffreBrute $brute): void
    {
        $this->entreprise ??= TexteBorne::raccourcir($brute->entreprise, self::ENTREPRISE_MAX);
        $this->lieu ??= TexteBorne::raccourcir($brute->lieu, self::LIEU_MAX);
        $this->remote = $this->remote || $brute->remote;
        $this->contrat ??= TexteBorne::raccourcir($brute->contrat, self::CONTRAT_MAX);
        $this->publieeLe ??= $brute->publieeLe;
        $this->expireLe ??= $brute->expireLe;
        $this->description ??= TexteBorne::raccourcir($brute->description, self::DESCRIPTION_MAX);
        // « ?? null » : une offre gardée en cache avant l'ajout du champ n'a pas la propriété.
        $this->texteComplet ??= TexteBorne::raccourcir($brute->texteComplet ?? null, self::SOURCE_AJOUT === $brute->source ? self::TEXTE_AJOUT_MAX : self::TEXTE_COMPLET_MAX);
        $this->recevoirSalaire($brute);
    }

    /**
     * Texte, montants et devise vont toujours ensemble. Règle stable : le salaire appartient au lien (source + identifiant)
     * qui l'a donné ; lui seul le remplace. Une autre source ne remplit qu'un salaire vide, ce qui évite qu'il change à
     * chaque passage quand deux sources donnent des montants différents. Sans salaire reçu, l'ancien reste.
     */
    private function recevoirSalaire(OffreBrute $brute): void
    {
        if (null === $brute->salaireTexte && null === $brute->salaireMin && null === $brute->salaireMax) {
            return;
        }
        $origine = $brute->source.':'.$brute->idExterne;
        $vide = null === $this->salaireTexte && null === $this->salaireMin && null === $this->salaireMax;
        if (!$vide && !$this->aDonneLeSalaire($brute, $origine)) {
            return;
        }
        $this->salaireTexte = TexteBorne::raccourcir($brute->salaireTexte, self::SALAIRE_TEXTE_MAX);
        $this->salaireMin = self::borneMontant($brute->salaireMin);
        $this->salaireMax = self::borneMontant($brute->salaireMax);
        $this->salaireDevise = TexteSalaire::devise($brute->salaireDevise ?? null);
        $this->salaireOrigine = $origine;
    }

    /**
     * Pour une offre enregistrée avant que l'origine soit notée, on la reconnaît à son premier lien (le plus ancien),
     * ou à un texte de salaire identique.
     */
    private function aDonneLeSalaire(OffreBrute $brute, string $origine): bool
    {
        if (null !== $this->salaireOrigine) {
            return $origine === $this->salaireOrigine;
        }
        $premier = $this->liens->first();

        return (false !== $premier && $premier === $this->trouverLien($brute->source, $brute->idExterne))
            || (null !== $brute->salaireTexte && TexteBorne::raccourcir($brute->salaireTexte, self::SALAIRE_TEXTE_MAX) === $this->salaireTexte);
    }

    /** Date d'expiration dépassée, ou plus aucune source ne la renvoie depuis au moins $absencesMax exécutions. */
    public function devraitExpirer(int $absencesMax, \DateTimeImmutable $maintenant): bool
    {
        if (null !== $this->expireLe && $this->expireLe < $maintenant) {
            return true;
        }
        // Le lien d'une annonce collée n'est jamais relu par la veille : il ne compte pas.
        $veille = $this->liensDeVeille();
        foreach ($veille as $lien) {
            if ($lien->getAbsences() < $absencesMax) {
                return false;
            }
        }

        return !$veille->isEmpty();
    }

    private static function borneIntitule(string $intitule): string
    {
        return (string) TexteBorne::raccourcir($intitule, self::INTITULE_MAX);
    }

    private static function borneMontant(?int $montant): ?int
    {
        return null === $montant || $montant < 0 || $montant > self::MONTANT_MAX ? null : $montant;
    }

    /** Renvoyée par une source : elle n'est plus « expirée », sauf si sa date d'expiration est dépassée. */
    public function marquerVue(\DateTimeImmutable $le): void
    {
        $this->derniereVue = $le;
        $this->expiree = null !== $this->expireLe && $this->expireLe < $le;
    }
}
