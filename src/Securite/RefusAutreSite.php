<?php

declare(strict_types=1);

namespace App\Securite;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Une page d'un autre site ouverte dans le navigateur peut envoyer des requêtes à l'appli. Le jeton CSRF empêche
 * l'action, mais trop tard : la requête est refusée ici, juste après RefusHoteInconnu, avant session, routeur et base.
 * Seule l'ouverture normale d'une page (lien suivi depuis un e-mail ou un autre site) reste admise.
 */
final class RefusAutreSite
{
    public const MESSAGE = "Cette action vient d'un autre site : l'appli l'a refusée.\n\n"
        ."Ouvrez l'appli dans son propre onglet, puis réessayez.\n";

    private const PRIORITE = 4095;
    /** « same-site » n'y est pas : un autre port de localhost est un autre programme. */
    private const SITES_ADMIS = ['same-origin', 'none'];
    private const METHODES_OUVERTURE = ['GET', 'HEAD'];
    private const METHODES_SANS_EFFET = ['GET', 'HEAD', 'OPTIONS'];

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::PRIORITE)]
    public function surRequete(RequestEvent $evenement): void
    {
        if ($evenement->isMainRequest() && !$this->admise($evenement->getRequest())) {
            $evenement->setResponse(new Response(self::MESSAGE, Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain; charset=UTF-8']));
        }
    }

    private function admise(Request $requete): bool
    {
        $site = $requete->headers->get('Sec-Fetch-Site');
        if (null === $site) {
            return $this->admiseSansSecFetch($requete);
        }

        return in_array($site, self::SITES_ADMIS, true) || $this->ouvreUnePage($requete);
    }

    /** Navigation en pleine page, en lecture : une iframe annonce « iframe » et reste refusée. */
    private function ouvreUnePage(Request $requete): bool
    {
        return in_array($requete->getRealMethod(), self::METHODES_OUVERTURE, true)
            && 'navigate' === $requete->headers->get('Sec-Fetch-Mode')
            && 'document' === $requete->headers->get('Sec-Fetch-Dest');
    }

    /** Vieux navigateur, ou HTTP hors localhost : il reste l'en-tête Origin des requêtes qui écrivent. */
    private function admiseSansSecFetch(Request $requete): bool
    {
        $origine = $requete->headers->get('Origin');
        if (null === $origine || in_array($requete->getRealMethod(), self::METHODES_SANS_EFFET, true)) {
            return true;
        }
        $adresse = $this->hoteEtPort($origine);

        return null !== $adresse && 0 === strcasecmp($adresse, (string) $requete->headers->get('Host'));
    }

    /**
     * « hôte » ou « hôte:port » d'une origine, comme l'écrit l'en-tête Host ; null si elle est « null » ou illisible.
     * Le schéma est ignoré : derrière Tailscale, l'appli reçoit du HTTP alors que la page est en HTTPS.
     */
    private function hoteEtPort(string $origine): ?string
    {
        $parties = parse_url($origine);
        if (!is_array($parties) || !isset($parties['host'])) {
            return null;
        }

        return $parties['host'].(isset($parties['port']) ? ':'.$parties['port'] : '');
    }
}
