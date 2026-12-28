<?php

declare(strict_types=1);

namespace App\Notification;

use Psr\Http\Message\ResponseInterface;

/**
 * La raison d'un envoi refusé, bonne à journaliser : hôte du service push, statut HTTP et code « reason » du corps JSON
 * (« web.push.apple.com, 400, BadWebPushTopic »). Jamais le chemin de l'endpoint, qui est un secret.
 */
final class RaisonEchecPush
{
    private const LONGUEUR_HOTE_MAX = 100;
    private const OCTETS_CORPS_MAX = 2048;
    private const FORMAT_CODE = '/^[A-Za-z0-9_]{1,64}$/D';

    public static function depuis(string $endpoint, ?ResponseInterface $reponse): string
    {
        $hote = substr((string) parse_url($endpoint, \PHP_URL_HOST), 0, self::LONGUEUR_HOTE_MAX) ?: 'service push inconnu';
        if (null === $reponse) {
            return $hote.', pas de réponse (réseau)';
        }
        $code = self::code($reponse);

        return $hote.', '.$reponse->getStatusCode().(null === $code ? '' : ', '.$code);
    }

    private static function code(ResponseInterface $reponse): ?string
    {
        $corps = $reponse->getBody();
        // La bibliothèque a pu lire le corps avant nous.
        if ($corps->isSeekable()) {
            $corps->rewind();
        }
        $donnees = json_decode($corps->read(self::OCTETS_CORPS_MAX), true);
        $code = is_array($donnees) ? ($donnees['reason'] ?? null) : null;

        return is_string($code) && 1 === preg_match(self::FORMAT_CODE, $code) ? $code : null;
    }
}
