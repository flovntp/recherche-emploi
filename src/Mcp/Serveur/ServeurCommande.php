<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use App\Mcp\ContexteMcp;
use Mcp\Server\Transport\StdioTransport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Serveur MCP en stdio : lancé par l'appli (claude -p --mcp-config) comme processus local, donc sans jeton.
 * La sortie standard appartient au protocole : rien d'autre n'y est écrit.
 */
#[AsCommand(name: 'app:mcp:serveur', description: 'Lance le serveur MCP en stdio (pour la discussion dans l\'appli ; ne rien écrire sur la sortie standard)')]
final class ServeurCommande extends Command
{
    public function __construct(
        private readonly ConstructeurServeur $serveur,
        private readonly ContexteMcp $contexte,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Un avertissement PHP sur la sortie standard casserait le flux JSON-RPC.
        ini_set('display_errors', 'stderr');
        $this->contexte->definirOrigine(ContexteMcp::ORIGINE_STDIO);
        $code = $this->serveur->construire()->run(new StdioTransport());

        return is_int($code) ? $code : Command::SUCCESS;
    }
}
