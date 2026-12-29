<?php

declare(strict_types=1);

namespace App\Offre;

/** Le tarif journalier écrit dans le texte d'une annonce, quand rien d'autre ne donne le salaire. */
final class TarifJournalier
{
    /** « TJM : 510 », « Taux journalier (TJM): 400 - 510 € », « 510 €/jour », « 400 à 510 € par jour ». */
    private const MOTIF = '/(?|(?:\bTJM\b|\b(?:taux|tarif) journalier\b)[\s:)]*(?:entre|de|max\.?)?\s*(\d{3,4})(?!\d)(?:\s*€?\s*(?:[-–]|à|et)\s*(\d{3,4})(?!\d))?'
        .'|(?<!\d)(\d{3,4})(?:\s*€?\s*(?:[-–]|à|et)\s*(\d{3,4}))?\s*(?:€|euros?)\s*(?:\/|par)\s*j(?:our)?\b)/iu';

    /** « 510 €/jour » ou « 400 – 510 €/jour » ; null si l'annonce n'en donne pas. */
    public static function lire(string $annonce): ?string
    {
        return 1 === preg_match(self::MOTIF, $annonce, $montants) ? implode(' – ', \array_slice($montants, 1))."\u{A0}€/jour" : null;
    }
}
