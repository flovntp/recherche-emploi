<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

/** Texte « Je vais noter… » d'une proposition : ancienne → nouvelle valeur de chaque champ, élément par élément. */
final class ResumeProposition
{
    public const MESSAGE_ATTENTE = 'Proposition en attente de confirmation dans l\'appli : rien n\'est modifié tant que l\'utilisateur n\'a pas confirmé.';
    private const VIDE = '(vide)';

    /** @return list<string> */
    public static function lignes(PropositionEcriture $proposition): array
    {
        $lignes = [];
        foreach ($proposition->getElements() as $position => $element) {
            $lignes[] = sprintf('%d. %s', $position + 1, $element['titre']);
            foreach ($element['changements'] as $changement) {
                $lignes[] = sprintf('   - %s : %s → %s', $changement['champ'], self::valeur($changement['avant']), self::valeur($changement['apres']));
            }
        }

        return $lignes;
    }

    /**
     * Réponse de l'outil d'écriture : identifiant, état et résumé lisible.
     *
     * @return array<string, mixed>
     */
    public static function reponse(PropositionEcriture $proposition): array
    {
        return [
            'proposition_id' => $proposition->getId(),
            'etat' => $proposition->getEtat()->value,
            'message' => self::MESSAGE_ATTENTE,
            'je_vais_noter' => self::lignes($proposition),
        ];
    }

    private static function valeur(?string $valeur): string
    {
        return null === $valeur || '' === $valeur ? self::VIDE : $valeur;
    }
}
