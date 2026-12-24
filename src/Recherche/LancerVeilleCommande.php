<?php

declare(strict_types=1);

namespace App\Recherche;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:veille:lancer', description: 'Exécute toutes les recherches actives maintenant (sans attendre le planning)')]
final class LancerVeilleCommande extends Command
{
    public function __construct(private readonly LanceurVeille $lanceur)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $bilan = $this->lanceur->lancer();
        $io->success(sprintf('%d recherche(s) exécutée(s), %d nouvelle(s) offre(s), %d offre(s) expirée(s).', $bilan['recherches'], $bilan['nouvelles'], $bilan['expirees']));
        foreach ($bilan['erreurs'] as $erreur) {
            $io->warning($erreur);
        }

        return [] === $bilan['erreurs'] ? Command::SUCCESS : Command::FAILURE;
    }
}
