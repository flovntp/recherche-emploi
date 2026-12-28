<?php

declare(strict_types=1);

namespace App\Reglages;

use App\Candidature\PlanRelance;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Réglages de l'instance (une seule ligne, id 1). Aucun secret : jetons et clés restent dans l'environnement. */
#[ORM\Entity]
#[ORM\Table(name: 'reglages')]
class Reglages
{
    public const ID_UNIQUE = 1;
    public const EXECUTIONS_PAR_JOUR_DEFAUT = 4;
    /** Fréquences proposées (exécutions par jour). */
    public const FREQUENCES = [1, 2, 3, 4, 6, 8, 12, 24];

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $id = self::ID_UNIQUE;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $fournisseurActif = null;

    /** @var array<string, array{binaire?: string, delai?: int}> réglages par identifiant de fournisseur */
    #[ORM\Column(type: Types::JSON)]
    private array $parametresIa = [];

    /** Nombre d'exécutions de la veille par jour (planification Scheduler). */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => self::EXECUTIONS_PAR_JOUR_DEFAUT])]
    private int $executionsParJour = self::EXECUTIONS_PAR_JOUR_DEFAUT;

    /** Délai (jours) entre l'envoi d'une candidature et sa relance prévue. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => PlanRelance::DELAI_DEFAUT_JOURS])]
    private int $relanceJours = PlanRelance::DELAI_DEFAUT_JOURS;

    /** Notification du matin pour les relances arrivées à échéance. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $rappelRelances = true;

    /** Jour (heure de Paris) du dernier rappel des relances. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dernierRappelRelances = null;

    /** Ville par défaut des recherches « ville + rayon » ; vide : variable DEFAULT_CITY. */
    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $villeParDefaut = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $rayonParDefautKm = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $derniereVeille = null;

    /** Les offres vues pour la première fois après cette date sont « nouvelles ». */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $visiteOffresReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $visiteOffresDernierAcces = null;

    public function getExecutionsParJour(): int
    {
        return $this->executionsParJour;
    }

    public function setExecutionsParJour(int $executions): void
    {
        $this->executionsParJour = $executions;
    }

    public function getRelanceJours(): int
    {
        return $this->relanceJours;
    }

    public function setRelanceJours(int $jours): void
    {
        $this->relanceJours = max(1, min(PlanRelance::DELAI_MAX_JOURS, $jours));
    }

    public function isRappelRelances(): bool
    {
        return $this->rappelRelances;
    }

    public function setRappelRelances(bool $rappel): void
    {
        $this->rappelRelances = $rappel;
    }

    public function getDernierRappelRelances(): ?\DateTimeImmutable
    {
        return $this->dernierRappelRelances;
    }

    public function setDernierRappelRelances(?\DateTimeImmutable $jour): void
    {
        $this->dernierRappelRelances = $jour;
    }

    public function getVilleParDefaut(): ?string
    {
        return $this->villeParDefaut;
    }

    public function setVilleParDefaut(?string $ville): void
    {
        $ville = null === $ville ? null : trim($ville);
        $this->villeParDefaut = '' === $ville ? null : $ville;
    }

    public function getRayonParDefautKm(): ?int
    {
        return $this->rayonParDefautKm;
    }

    public function setRayonParDefautKm(?int $rayon): void
    {
        $this->rayonParDefautKm = $rayon;
    }

    public function getDerniereVeille(): ?\DateTimeImmutable
    {
        return $this->derniereVeille;
    }

    public function setDerniereVeille(?\DateTimeImmutable $le): void
    {
        $this->derniereVeille = $le;
    }

    public function getVisiteOffresReference(): ?\DateTimeImmutable
    {
        return $this->visiteOffresReference;
    }

    public function getVisiteOffresDernierAcces(): ?\DateTimeImmutable
    {
        return $this->visiteOffresDernierAcces;
    }

    public function noterVisiteOffres(?\DateTimeImmutable $reference, \DateTimeImmutable $acces): void
    {
        $this->visiteOffresReference = $reference;
        $this->visiteOffresDernierAcces = $acces;
    }

    public function getFournisseurActif(): ?string
    {
        return $this->fournisseurActif;
    }

    public function setFournisseurActif(?string $identifiant): void
    {
        $this->fournisseurActif = '' === $identifiant ? null : $identifiant;
    }

    /** @return array<string, array{binaire?: string, delai?: int}> */
    public function getParametresIa(): array
    {
        return $this->parametresIa;
    }

    /** @param array<string, array{binaire?: string, delai?: int}> $parametres */
    public function setParametresIa(array $parametres): void
    {
        $this->parametresIa = $parametres;
    }
}
