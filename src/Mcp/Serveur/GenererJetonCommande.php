<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use App\Configuration\CoffreSecrets;
use App\Configuration\ErreurSecret;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Génère le jeton de /mcp, l'enregistre chiffré dans le coffre et l'affiche une seule fois. */
#[AsCommand(name: 'app:mcp:generer-jeton', description: 'Génère un jeton pour /mcp (32 octets aléatoires, en hexadécimal), l\'enregistre chiffré et l\'affiche une seule fois')]
final class GenererJetonCommande extends Command
{
    private const OCTETS = 32;

    public function __construct(
        private readonly CoffreSecrets $coffre,
        private readonly string $adresseBase,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $jeton = bin2hex(random_bytes(self::OCTETS));
        try {
            $this->coffre->enregistrer(CoffreSecrets::MCP_TOKEN, $jeton);
        } catch (ErreurSecret $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if ($jeton !== $this->coffre->lire(CoffreSecrets::MCP_TOKEN)) {
            $io->warning('MCP_TOKEN est aussi défini dans l\'environnement et reste PRIORITAIRE : ce jeton ne sera pas utilisé tant que cette variable existe.');
        }
        $adresse = rtrim($this->adresseBase, '/').'/mcp';
        $io->writeln('Jeton MCP (affiché une seule fois, déjà enregistré chiffré) :');
        $io->writeln($jeton);
        $io->newLine();
        $io->writeln('Claude Code :');
        $io->writeln(sprintf('claude mcp add --transport http vntp-emploi %s --header "Authorization: Bearer %s"', $adresse, $jeton));
        $io->newLine();
        $io->text([
            sprintf('Adresse déduite de DEFAULT_URI (%s) : à remplacer par l\'adresse Tailscale si besoin.', $this->adresseBase),
            'Claude Desktop : « npx mcp-remote '.$adresse.' --header "Authorization: Bearer <jeton>" ».',
            'Relancer cette commande remplace le jeton : les clients déjà configurés devront recevoir le nouveau.',
        ]);

        return Command::SUCCESS;
    }
}
