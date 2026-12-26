<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\TypeProposition;

/**
 * Ce que la carte « Je vais noter… » affiche d'une proposition : état (attente, noté, annulé), et pour chaque élément
 * l'objet, création ou mise à jour, et ancienne → nouvelle valeur de chaque champ. Tout ce texte vient de l'IA : Twig l'échappe.
 */
final readonly class VueProposition
{
    public const ATTENTE = 'attente';
    public const NOTE = 'note';
    public const ANNULE = 'annule';

    /** Route et libellé du lien affiché sous une carte notée. */
    private const LIENS = [
        'profil' => ['profil', 'Voir le Profil'],
        'recherche' => ['recherches', 'Voir les recherches'],
        'candidature' => ['suivi', 'Voir le Suivi'],
        'mise_a_jour_candidature' => ['suivi', 'Voir le Suivi'],
        'echange' => ['suivi', 'Voir le Suivi'],
        'metier' => ['bibliotheque', 'Voir la bibliothèque de CV'],
    ];

    /**
     * @param list<array{position: int, titre: string, creation: bool, changements: list<array{champ: string, avant: ?string, apres: ?string}>, etat: string, message: ?string}> $elements
     * @param array{0: string, 1: string}|null                                                                                                                               $lien
     */
    public function __construct(
        public int $id,
        public string $statut,
        public array $elements,
        public ?array $lien,
    ) {
    }

    public static function depuis(PropositionEcriture $proposition): self
    {
        $statut = match ($proposition->getEtat()) {
            EtatProposition::EnAttente => self::ATTENTE,
            EtatProposition::Appliquee => self::NOTE,
            EtatProposition::Annulee => self::ANNULE,
        };
        $elements = [];
        foreach ($proposition->getElements() as $position => $element) {
            $elements[] = [
                'position' => $position,
                'titre' => $element['titre'],
                'creation' => 1 === preg_match('/\.(creer|ajouter)$/', $element['action']),
                'changements' => $element['changements'],
                'etat' => $element['etat'],
                'message' => $element['message'],
            ];
        }

        return new self((int) $proposition->getId(), $statut, $elements, self::lien($proposition->getType()));
    }

    /** Plusieurs écritures : une case par écriture et un compteur sur le bouton. */
    public function groupee(): bool
    {
        return count($this->elements) > 1;
    }

    public function nombreNotes(): int
    {
        return count(array_filter($this->elements, static fn (array $e): bool => EtatElement::Appliquee->value === $e['etat']));
    }

    /** @return array{0: string, 1: string}|null */
    private static function lien(TypeProposition $type): ?array
    {
        return self::LIENS[$type->value] ?? null;
    }
}
