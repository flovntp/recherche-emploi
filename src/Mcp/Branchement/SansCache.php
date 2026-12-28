<?php

declare(strict_types=1);

namespace App\Mcp\Branchement;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * La réponse qui contient le jeton qui vient d'être créé n'est gardée nulle part : ni par le navigateur
 * (Cache-Control: no-store), ni par le cache de Turbo (balise turbo-cache-control dans l'en-tête de la page).
 */
final class SansCache
{
    private const ATTRIBUT = '_sans_cache';
    private const BALISE = '<meta name="turbo-cache-control" content="no-cache">';

    public static function exiger(Request $requete): void
    {
        $requete->attributes->set(self::ATTRIBUT, true);
    }

    #[AsEventListener(event: 'kernel.response')]
    public function surReponse(ResponseEvent $evenement): void
    {
        if (!$evenement->getRequest()->attributes->getBoolean(self::ATTRIBUT)) {
            return;
        }
        $reponse = $evenement->getResponse();
        $reponse->headers->addCacheControlDirective('no-store');
        $contenu = $reponse->getContent();
        if (false !== $contenu) {
            $reponse->setContent(str_replace('</head>', self::BALISE.'</head>', $contenu));
        }
    }
}
