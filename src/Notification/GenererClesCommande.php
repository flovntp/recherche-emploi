<?php

declare(strict_types=1);

namespace App\Notification;

use App\Configuration\ErreurSecret;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:notifications:generer-cles', description: 'Crée les clés VAPID des notifications push (la clé privée est chiffrée dans le coffre)')]
final class GenererClesCommande extends Command
{
    public function __construct(private readonly CreationCles $creation)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('forcer', null, InputOption::VALUE_NONE, 'Remplace des clés existantes : tous les appareils abonnés devront se réabonner');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->creation->existent() && !$input->getOption('forcer')) {
            $io->warning('Les clés des notifications existent déjà. Les remplacer désabonne tous les appareils : relancez avec --forcer si c\'est voulu.');

            return Command::SUCCESS;
        }
        try {
            $this->creation->remplacer();
        } catch (ErreurSecret $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success('Clés créées. La clé privée est chiffrée dans le coffre, la clé publique est servie à l\'appli (GET /notifications/cle).');
        $io->note('Si VAPID_PRIVATE_KEY ou VAPID_PUBLIC_KEY est aussi définie dans l\'environnement, elle reste prioritaire sur ces clés.');

        return Command::SUCCESS;
    }
}
