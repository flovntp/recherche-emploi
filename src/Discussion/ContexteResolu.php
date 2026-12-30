<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use App\Candidature\Candidature;
use App\Offre\Offre;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** Le sujet tel qu'il existe au moment de la lecture : une offre (avec son CV adapté, s'il y en a un), une candidature ou une page. */
#[Exclude]
final readonly class ContexteResolu
{
    private function __construct(
        public ?Offre $offre = null,
        public ?VarianteCv $variante = null,
        public ?Candidature $candidature = null,
        public ?PageDiscussion $page = null,
    ) {
    }

    public static function offre(Offre $offre, ?VarianteCv $variante): self
    {
        return new self(offre: $offre, variante: $variante);
    }

    public static function candidature(Candidature $candidature): self
    {
        return new self(candidature: $candidature);
    }

    public static function page(PageDiscussion $page): self
    {
        return new self(page: $page);
    }

    public function libelle(): string
    {
        return match (true) {
            null !== $this->offre => implode(' · ', array_filter([$this->offre->getIntitule(), $this->offre->getEntreprise()])),
            null !== $this->candidature => $this->candidature->getEntreprise().' · '.$this->candidature->getIntitule(),
            default => 'page '.$this->page?->libelle(),
        };
    }
}
