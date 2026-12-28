<?php

declare(strict_types=1);

namespace App\Notification;

/**
 * Seuls les services push connus sont acceptés comme endpoint : sinon un abonnement forgé ferait envoyer des requêtes du
 * serveur vers n'importe quelle adresse. https obligatoire, ni identifiants dans l'adresse, ni port autre que 443.
 */
final class EndpointPush
{
    /** Hôtes exacts : Chrome/Android (FCM), Firefox, Safari. */
    private const HOTES = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];
    /** Suffixes (avec le point) : Safari/iOS (*.push.apple.com), Edge (*.notify.windows.com). */
    private const SUFFIXES = ['.push.apple.com', '.notify.windows.com'];

    public static function estAutorise(string $endpoint): bool
    {
        if (strlen($endpoint) > AbonnementPush::ENDPOINT_LONGUEUR_MAX) {
            return false;
        }
        $parties = parse_url($endpoint);
        if (false === $parties || 'https' !== strtolower($parties['scheme'] ?? '') || isset($parties['user']) || isset($parties['pass'])) {
            return false;
        }
        if (isset($parties['port']) && 443 !== $parties['port']) {
            return false;
        }

        return self::hoteConnu(strtolower((string) ($parties['host'] ?? '')));
    }

    private static function hoteConnu(string $hote): bool
    {
        if (in_array($hote, self::HOTES, true)) {
            return true;
        }
        foreach (self::SUFFIXES as $suffixe) {
            if (str_ends_with($hote, $suffixe)) {
                return true;
            }
        }

        return false;
    }
}
