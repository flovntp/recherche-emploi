<?php

declare(strict_types=1);

namespace App\Securite;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * En-têtes de protection des réponses. docker/Caddyfile les pose déjà en Docker : ceci protège l'installation sans
 * Docker. L'appli n'affiche aucune de ses pages dans un cadre, elle refuse donc d'être encadrée.
 */
final class EntetesSecurite
{
    private const ENTETES = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
    ];

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function surReponse(ResponseEvent $evenement): void
    {
        if (!$evenement->isMainRequest()) {
            return;
        }
        $entetes = $evenement->getResponse()->headers;
        foreach (self::ENTETES as $nom => $valeur) {
            if (!$entetes->has($nom)) {
                $entetes->set($nom, $valeur);
            }
        }
    }
}
