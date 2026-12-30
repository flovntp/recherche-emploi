<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Configuration\CoffreSecrets;

/** Le titre que l'IA donne à une conversation générale : balise « <titre> » de sa réponse, ou champ « titre ». */
final class TitreIa
{
    private const BALISE = '~<titre>(.*?)</titre>~isu';
    private const LONGUEUR_MAX = 80;

    /** @return array{0: string, 1: ?string} le texte sans la balise, et ce qu'elle contenait */
    public static function detacher(string $texte): array
    {
        if (!preg_match_all(self::BALISE, $texte, $trouvees)) {
            return [$texte, null];
        }

        return [trim((string) preg_replace(self::BALISE, '', $texte)), $trouvees[1][array_key_last($trouvees[1])]];
    }

    /** Null s'il ne reste rien. Le masquage précède la coupe : un secret tronqué ne serait plus reconnu. */
    public static function nettoyer(string $titre, CoffreSecrets $coffre): ?string
    {
        $titre = (string) preg_replace('/<[^>]*>/u', '', $titre);
        $titre = (string) preg_replace(['/[\s\p{Z}\p{Cc}]+/u', '/\p{Cf}+/u'], [' ', ''], $titre);
        $titre = trim(mb_substr(trim($coffre->masquer($titre)), 0, self::LONGUEUR_MAX));

        return '' === $titre ? null : $titre;
    }
}
