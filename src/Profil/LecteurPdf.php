<?php

declare(strict_types=1);

namespace App\Profil;

use Smalot\PdfParser\Parser;

/** Extrait le texte d'un PDF (smalot/pdfparser). */
class LecteurPdf
{
    private const TEXTE_MIN = 40;

    /** @throws ErreurProfil PDF illisible ou sans texte (ex. scan) */
    public function texte(string $contenuPdf): string
    {
        try {
            $texte = (new Parser())->parseContent($contenuPdf)->getText();
        } catch (\Throwable) {
            throw new ErreurProfil('Ce PDF est illisible ou corrompu.');
        }
        $texte = trim((string) preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", $texte) ?? ''));
        if (mb_strlen($texte) < self::TEXTE_MIN) {
            throw new ErreurProfil('Ce PDF ne contient pas de texte exploitable (un scan ou une image ?). Déposez un PDF exporté depuis un traitement de texte.');
        }

        return $texte;
    }
}
