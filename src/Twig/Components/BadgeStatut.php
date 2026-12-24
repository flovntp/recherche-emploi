<?php

declare(strict_types=1);

namespace App\Twig\Components;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Statut d'une candidature, en couleur plus libellé (R2, R15).
 * Le jaune (relance due cette semaine) passe avant le vert ; un statut inconnu reste gris.
 */
#[AsTwigComponent]
final class BadgeStatut
{
    public const COULEURS = [
        'À envoyer' => 'gris',
        'Envoyée' => 'bleu',
        'Contactée' => 'bleu',
        'Entretien technique' => 'vert',
        'Entretien RH' => 'vert',
        'Offre reçue' => 'vert',
        'Refusée' => 'rouge',
        'Sans réponse' => 'gris',
    ];

    public string $statut;
    public bool $relanceDue = false;

    public function couleur(): string
    {
        if ($this->relanceDue) {
            return 'jaune';
        }

        return self::COULEURS[$this->statut] ?? 'gris';
    }
}
