<?php

declare(strict_types=1);

namespace App\Assistant;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tant que la configuration est incomplète, les écrans principaux (en GET) renvoient vers l'assistant, sauf si
 * l'utilisateur a choisi « Plus tard » pendant cette session (R25). Jamais pour les routes techniques :
 * assets, profileur, téléchargements, /mcp, ni pour une requête POST.
 */
final class RedirectionVersAssistant
{
    public const CLE_SESSION_PLUS_TARD = 'assistant_plus_tard';

    /** Écrans de la navigation principale. */
    private const ROUTES_PRINCIPALES = ['offres', 'suivi', 'tableau_de_bord', 'bibliotheque'];

    public function __construct(
        private readonly SuiviAssistant $suivi,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    #[AsEventListener(event: 'kernel.request', priority: 0)]
    public function surRequete(RequestEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        if (!$evenement->isMainRequest() || !$this->estEcranPrincipal($requete) || $this->plusTard($requete)) {
            return;
        }
        if (null !== $this->suivi->courante()) {
            $evenement->setResponse(new RedirectResponse($this->urls->generate('assistant')));
        }
    }

    private function estEcranPrincipal(Request $requete): bool
    {
        return $requete->isMethod('GET') && in_array($requete->attributes->get('_route'), self::ROUTES_PRINCIPALES, true);
    }

    private function plusTard(Request $requete): bool
    {
        return $requete->hasPreviousSession() && true === $requete->getSession()->get(self::CLE_SESSION_PLUS_TARD);
    }
}
