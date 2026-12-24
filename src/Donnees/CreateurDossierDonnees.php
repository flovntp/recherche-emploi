<?php

declare(strict_types=1);

namespace App\Donnees;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelEvents;

/** Crée DATA_DIR (base SQLite, CV) avant la première requête ou commande si le dossier manque. */
final class CreateurDossierDonnees implements EventSubscriberInterface
{
    private const PRIORITE = 1024;

    public function __construct(#[Autowire('%env(resolve:DATA_DIR)%')] private readonly string $dossier)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['creer', self::PRIORITE],
            ConsoleEvents::COMMAND => ['creer', self::PRIORITE],
        ];
    }

    public function creer(): void
    {
        if (!is_dir($this->dossier)) {
            (new Filesystem())->mkdir($this->dossier, 0o750);
        }
    }
}
