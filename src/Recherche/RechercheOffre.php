<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Offre\Offre;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * « Cette recherche a déjà vu cette offre » : une offre est nouvelle pour une recherche tant que ce lien n'existe pas.
 * L'offre, elle, reste unique et partagée entre les recherches (fusion par empreinte).
 */
#[ORM\Entity(repositoryClass: RechercheOffreRepository::class)]
#[ORM\Table(name: 'recherche_offre')]
#[ORM\UniqueConstraint(name: 'uniq_recherche_offre', columns: ['recherche_id', 'offre_id'])]
#[ORM\Index(name: 'idx_recherche_offre_offre', columns: ['offre_id'])]
class RechercheOffre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'liensOffres')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Recherche $recherche;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Offre $offre;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $trouveeLe;

    /** Quand la notification qui annonçait cette offre est partie ; nul : jamais notifiée. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $notifieeLe = null;

    public function __construct(Recherche $recherche, Offre $offre, \DateTimeImmutable $trouveeLe)
    {
        $this->recherche = $recherche;
        $this->offre = $offre;
        $this->trouveeLe = $trouveeLe;
    }

    public function getRecherche(): Recherche
    {
        return $this->recherche;
    }

    public function getOffre(): Offre
    {
        return $this->offre;
    }

    public function getTrouveeLe(): \DateTimeImmutable
    {
        return $this->trouveeLe;
    }

    public function getNotifieeLe(): ?\DateTimeImmutable
    {
        return $this->notifieeLe;
    }
}
