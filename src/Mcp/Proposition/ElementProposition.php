<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/**
 * Une écriture proposée, cochable à part dans une proposition groupée.
 * `donnees` est ce que l'appliqueur recevra (déjà validé) ; `changements` ne sert qu'à l'affichage « Je vais noter… ».
 */
final readonly class ElementProposition
{
    /**
     * @param array<string, mixed>                                        $donnees
     * @param list<array{champ: string, avant: ?string, apres: ?string}> $changements
     */
    public function __construct(
        public string $action,
        public string $titre,
        public array $donnees,
        public array $changements,
    ) {
    }

    /** @return array<string, mixed> forme gardée en base, avec l'état de l'élément */
    public function enregistrable(): array
    {
        return [
            'action' => $this->action,
            'titre' => $this->titre,
            'donnees' => $this->donnees,
            'changements' => $this->changements,
            'etat' => EtatElement::EnAttente->value,
            'message' => null,
        ];
    }
}
