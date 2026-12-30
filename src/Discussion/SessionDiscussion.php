<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une conversation : ses messages (MessageDiscussion), l'identifiant de session de Claude à reprendre avec --resume,
 * et ce dont on y parle : rien, une page, une offre (avec au besoin son CV adapté) ou une candidature.
 */
#[ORM\Entity]
#[ORM\Table(name: 'discussion_session')]
#[ORM\Index(name: 'idx_discussion_session_variante', columns: ['variante_id'])]
class SessionDiscussion
{
    private const TITRE_SANS_MESSAGE = 'Discussion';
    private const EXTRAIT_MAX = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** Libellé de l'offre ou de la candidature, ou titre donné par l'IA à une conversation générale. */
    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $titre = null;

    /** La plus haute est la conversation courante. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $rang = 0;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $sessionClaude = null;

    /** Jamais lue directement (Conversations::varianteDe) : la variante a pu être supprimée. */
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

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setTitre(?string $titre): void
    {
        $this->titre = $titre;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    /** Sans titre enregistré : le début du premier message de l'utilisateur. */
    public function titreAffiche(?string $premierMessage): string
    {
        if (null !== $this->titre && '' !== $this->titre) {
            return $this->titre;
        }
        $texte = trim((string) preg_replace('/\s+/u', ' ', $premierMessage ?? ''));
        if ('' === $texte) {
            return self::TITRE_SANS_MESSAGE;
        }

        return mb_strlen($texte) > self::EXTRAIT_MAX ? mb_substr($texte, 0, self::EXTRAIT_MAX).'…' : $texte;
    }

    public function getRang(): int
    {
        return $this->rang;
    }

    public function setRang(int $rang): void
    {
        $this->rang = $rang;
    }

    /** Ni offre ni candidature : la conversation suit les pages, et l'IA la titre. */
    public function estGenerale(): bool
    {
        return null === $this->sujet || str_starts_with($this->sujet, SujetDiscussion::PAGE.':');
    }

    public function getSessionClaude(): ?string
    {
        return $this->sessionClaude;
    }

    public function setSessionClaude(?string $session): void
    {
        $this->sessionClaude = $session;
    }

    /** Reposer le CV déjà choisi ne change rien. */
    public function poserContexte(VarianteCv $variante): void
    {
        if ($this->variante !== $variante) {
            $this->variante = $variante;
            $this->contexteNeuf = true;
        }
    }

    /** Le CV adapté reste : une conversation ne change de sujet que d'une page à l'autre, ou de candidature à son offre. */
    public function poserSujet(SujetDiscussion $sujet): void
    {
        if ($this->sujet !== $sujet->versChaine()) {
            $this->sujet = $sujet->versChaine();
            $this->contexteNeuf = true;
        }
    }

    /** Pour « Nouvelle discussion » : même sujet, même CV adapté ; une générale attend un nouveau titre. */
    public function reprendreSujet(self $source, ?VarianteCv $variante): void
    {
        $this->sujet = $source->sujet;
        $this->variante = $variante;
        $this->titre = $source->estGenerale() ? null : $source->titre;
        $this->contexteNeuf = null !== $source->sujet;
    }

    public function getSujet(): ?string
    {
        return $this->sujet;
    }

    /** L'empreinte reste : la session de Claude a toujours le bloc, il faudra lui dire qu'on n'en parle plus. */
    public function retirerContexte(): void
    {
        if (!$this->estGenerale()) {
            $this->titre = null;
        }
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
