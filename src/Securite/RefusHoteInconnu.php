<?php

declare(strict_types=1);

namespace App\Securite;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * L'appli n'a pas de page de connexion : elle ne répond qu'à cet ordinateur et à sa propre adresse (DEFAULT_URI).
 * Sans cela, un site malveillant dont le nom de domaine désigne soudain 127.0.0.1 (DNS rebinding) pourrait lire
 * et modifier les données depuis le navigateur. Passe avant tout le reste : ni session, ni base, ni jeton CSRF.
 */
final class RefusHoteInconnu
{
    public const MESSAGE = "Cette adresse n'est pas celle de l'appli.\n\n"
        ."Ouvrez l'appli par son adresse habituelle : http://localhost suivi de son port sur cet ordinateur, ou votre adresse Tailscale.\n"
        ."Si c'est bien votre adresse Tailscale, l'appli ne la connaît pas encore : suivez l'étape « Dire à l'appli son adresse » du README.\n";

    private const PRIORITE = 4096;
    private const HOTES_LOCAUX = ['localhost', '127.0.0.1', '[::1]'];

    public function __construct(#[Autowire('%env(DEFAULT_URI)%')] private readonly string $adresse)
    {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::PRIORITE)]
    public function surRequete(RequestEvent $evenement): void
    {
        if ($evenement->isMainRequest() && !$this->connu($evenement->getRequest())) {
            $evenement->setResponse(new Response(self::MESSAGE, Response::HTTP_BAD_REQUEST, ['Content-Type' => 'text/plain; charset=UTF-8']));
        }
    }

    private function connu(Request $requete): bool
    {
        try {
            $hote = $requete->getHost();
        } catch (SuspiciousOperationException) {
            return false;
        }

        return in_array($hote, self::HOTES_LOCAUX, true) || $hote === $this->hoteDeLAppli();
    }

    private function hoteDeLAppli(): ?string
    {
        $hote = parse_url($this->adresse, PHP_URL_HOST);

        return is_string($hote) ? strtolower($hote) : null;
    }
}
