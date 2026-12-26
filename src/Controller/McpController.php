<?php

declare(strict_types=1);

namespace App\Controller;

use App\Mcp\ContexteMcp;
use App\Mcp\Serveur\AuthentificationMcp;
use App\Mcp\Serveur\ConstructeurServeur;
use App\Mcp\Serveur\PontPsr7;
use App\Mcp\Serveur\TransportHttp;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Point /mcp (HTTP streamable) : mêmes outils que la commande app:mcp:serveur, derrière le jeton Bearer.
 *
 * Mode sans session : chaque requête est complète en elle-même (aucun Mcp-Session-Id), donc rien n'est à garder
 * d'une requête à l'autre sous PHP-FPM ou FrankenPHP, ni fichier de session à nettoyer. Les outils n'ont pas besoin
 * de session (ni notifications serveur → client, ni sampling) ; GET et DELETE reçoivent alors 405 du SDK.
 */
#[AsController]
final class McpController
{
    public function __construct(
        private readonly AuthentificationMcp $authentification,
        private readonly ConstructeurServeur $serveur,
        private readonly TransportHttp $transport,
        private readonly PontPsr7 $pont,
        private readonly ContexteMcp $contexte,
    ) {
    }

    #[Route('/mcp', name: 'mcp', methods: ['GET', 'POST', 'DELETE'])]
    public function __invoke(Request $requete): Response
    {
        $refus = $this->authentification->refus($requete);
        if (null !== $refus) {
            return $refus;
        }
        $this->contexte->definirOrigine(ContexteMcp::ORIGINE_HTTP);
        $reponse = $this->serveur->construire()->run($this->transport->creer($this->pont->requete($requete)));

        return $this->pont->reponse($reponse);
    }
}
