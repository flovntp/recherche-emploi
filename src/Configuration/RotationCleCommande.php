<?php

declare(strict_types=1);

namespace App\Configuration;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:secrets:rotation', description: 'Rechiffre tous les secrets avec une nouvelle clé maîtresse (APP_CLE_SECRETS_NOUVELLE)')]
final class RotationCleCommande extends Command
{
    public function __construct(
        private readonly ReChiffreurSecrets $rechiffreur,
        #[\SensitiveParameter] private readonly string $cleActuelle,
        #[\SensitiveParameter] private readonly string $cleNouvelle,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp('La clé actuelle est lue dans APP_CLE_SECRETS, la nouvelle dans APP_CLE_SECRETS_NOUVELLE (variables d\'environnement : la clé ne finit pas dans l\'historique du shell).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ('' === trim($this->cleNouvelle)) {
            $io->error('Renseignez la nouvelle clé dans APP_CLE_SECRETS_NOUVELLE (génération : php bin/console app:secrets:generer-cle).');

            return Command::FAILURE;
        }
        if (trim($this->cleNouvelle) === trim($this->cleActuelle)) {
            $io->error('La nouvelle clé est identique à l\'actuelle : rien à faire.');

            return Command::FAILURE;
        }
        try {
            $nombre = $this->rechiffreur->rotation(new ChiffreurSecrets($this->cleActuelle), new ChiffreurSecrets($this->cleNouvelle));
        } catch (ErreurSecret $e) {
            $io->error([$e->getMessage(), 'Aucune valeur n\'a été modifiée.']);

            return Command::FAILURE;
        }
        $io->success(sprintf('%d secret(s) rechiffré(s) avec la nouvelle clé.', $nombre));
        $io->text('Remplacez maintenant APP_CLE_SECRETS par la nouvelle clé dans .env.local, retirez APP_CLE_SECRETS_NOUVELLE, et sauvegardez la nouvelle clé à part.');

        return Command::SUCCESS;
    }
}
