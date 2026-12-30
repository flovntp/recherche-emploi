<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * La discussion en cours (une seule, un seul utilisateur) : identifiant de session de Claude, à reprendre avec --resume,
 * et ce dont on parle : un CV adapté, ou un sujet (offre, candidature, page). L'un exclut l'autre.
 */
#[ORM\Entity]
#[ORM\Table(name: 'discussion_session')]
#[ORM\Index(name: 'idx_discussion_session_variante', columns: ['variante_id'])]
class SessionDiscussion
{
    public const ID_UNIQUE = 1;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $id = self::ID_UNIQUE;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $sessionClaude = null;

    /** Jamais lue directement (HistoriqueDiscussion::varianteEnContexte) : la variante a pu être supprimée. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?VarianteCv $variante = null;

    /** « offre:ID », « candidature:ID » ou « page:CLE » (SujetDiscussion). */
    #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
    private ?string $sujet = null;

    /** Empreinte sha256 du dernier contexte réellement transmis dans la session de Claude. */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $contexteEnvoye = null;

    /** Vrai tant qu'aucun message n'est parti depuis que le contexte est posé. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $contexteNeuf = false;

    public function getSessionClaude(): ?string
    {
        return $this->sessionClaude;
    }

    public function setSessionClaude(?string $session): void
    {
        $this->sessionClaude = $session;
    }

    /** Reposer le contexte déjà posé ne change rien. */
    public function poserContexte(VarianteCv $variante): void
    {
        if ($this->variante !== $variante) {
            $this->variante = $variante;
            $this->sujet = null;
            $this->contexteNeuf = true;
        }
    }

    public function poserSujet(SujetDiscussion $sujet): void
    {
        if ($this->sujet !== $sujet->versChaine()) {
            $this->sujet = $sujet->versChaine();
            $this->variante = null;
            $this->contexteNeuf = true;
        }
    }

    public function getSujet(): ?string
    {
        return $this->sujet;
    }

    /** L'empreinte reste : la session de Claude a toujours le bloc, il faudra lui dire qu'on n'en parle plus. */
    public function retirerContexte(): void
    {
        $this->variante = null;
        $this->sujet = null;
        $this->contexteNeuf = false;
    }

    public function getContexteEnvoye(): ?string
    {
        return $this->contexteEnvoye;
    }

    public function setContexteEnvoye(?string $empreinte): void
    {
        $this->contexteEnvoye = $empreinte;
    }

    public function isContexteNeuf(): bool
    {
        return $this->contexteNeuf;
    }

    public function marquerContexteUtilise(): void
    {
        $this->contexteNeuf = false;
    }
}
