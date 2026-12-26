<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Configuration\CoffreSecrets;

/** Reconnaît un message qui contient une clé ou un jeton : un secret connu du coffre, ou une forme usuelle (sk-…, longue suite sans espace). */
class DetecteurSecret
{
    /** Préfixe « sk- » suivi d'au moins 8 caractères, ou 32 caractères et plus sans espace mêlant lettres et chiffres. */
    private const FORMES = ['/\bsk-[A-Za-z0-9_\-]{8,}/', '/(?<![\w\/.\-])(?=[A-Za-z0-9_\-+=]*\d)(?=[A-Za-z0-9_\-+=]*[A-Za-z])[A-Za-z0-9_\-+=]{32,}(?![\w\/.\-])/'];

    public function __construct(private readonly CoffreSecrets $coffre)
    {
    }

    public function contient(string $texte): bool
    {
        if ($this->coffre->masquer($texte) !== $texte) {
            return true;
        }
        foreach (self::FORMES as $forme) {
            if (1 === preg_match($forme, $texte)) {
                return true;
            }
        }

        return false;
    }
}
