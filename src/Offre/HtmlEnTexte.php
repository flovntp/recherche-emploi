<?php

declare(strict_types=1);

namespace App\Offre;

/** Texte lisible d'un contenu HTML : les fins de paragraphe et de puce deviennent des sauts de ligne, les entités sont décodées. */
final class HtmlEnTexte
{
    public static function convertir(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html) ?? $html;
        $texte = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Sans drapeau « u » : une page mal encodée doit garder son texte, pas devenir vide.
        $texte = str_replace("\u{A0}", ' ', $texte);

        return trim((string) preg_replace(['/[ \t]+/', '/\s*\n\s*/'], [' ', "\n"], $texte));
    }
}
