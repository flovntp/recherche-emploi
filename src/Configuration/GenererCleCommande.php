<?php

declare(strict_types=1);

namespace App\Configuration;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:secrets:generer-cle', description: 'Affiche une nouvelle clé maîtresse pour chiffrer les secrets en base (n\'écrit aucun fichier)')]
final class GenererCleCommande extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->writeln('APP_CLE_SECRETS='.ChiffreurSecrets::genererCle());
        $io->newLine();
        $io->text([
            'Ajoutez cette ligne à .env.local (jamais au dépôt), puis SAUVEGARDEZ la clé à part (gestionnaire de mots de passe).',
            'Sans elle, les secrets enregistrés dans l\'outil sont perdus : il faudra les saisir de nouveau.',
        ]);

        return Command::SUCCESS;
    }
}
