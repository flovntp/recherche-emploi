<?php

declare(strict_types=1);

namespace App\Configuration;

/** Secret impossible à chiffrer ou à déchiffrer. Le message est destiné à l'utilisateur et ne contient jamais une valeur ni la clé. */
final class ErreurSecret extends \RuntimeException
{
    public const MESSAGE_CLE_ABSENTE = 'Générez la clé maîtresse avec php bin/console app:secrets:generer-cle puis ajoutez-la à .env.local (APP_CLE_SECRETS).';
}
