<?php

declare(strict_types=1);

namespace App\Candidature;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une ligne de l'historique d'une candidature (échange saisi, ou changement de statut ajouté automatiquement). */
#[ORM\Entity]
#[ORM\Table(name: 'echange_candidature')]
#[ORM\Index(name: 'idx_echange_candidature', columns: ['candidature_id'])]
class Echange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'echanges')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Candidature $candidature;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $survenuLe;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    public function __construct(Candidature $candidature, string $texte, \DateTimeImmutable $survenuLe)
    {
        $this->candidature = $candidature;
        $this->texte = $texte;
        $this->survenuLe = $survenuLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSurvenuLe(): \DateTimeImmutable
    {
        return $this->survenuLe;
    }

    public function getTexte(): string
    {
        return $this->texte;
    }
}
