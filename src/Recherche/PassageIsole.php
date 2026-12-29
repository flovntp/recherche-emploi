<?php

declare(strict_types=1);

namespace App\Recherche;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/** Exécute une étape de la veille sans que son échec arrête les suivantes. */
class PassageIsole
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $registre,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Un échec est journalisé au niveau « error » (rien n'apparaît en dessous en production), puis l'EntityManager est
     * remis en état : les entités chargées avant sont alors détachées et doivent être relues.
     *
     * @template T of object|array|int
     *
     * @param \Closure(): T $etape
     * @param string        $message message lisible de l'échec, sans détail technique
     *
     * @return T|null null si l'étape a échoué
     */
    public function tenter(\Closure $etape, string $message): mixed
    {
        try {
            return $etape();
        } catch (\Throwable $e) {
            $this->logger->error($message, ['exception' => $e]);
            $this->repartir();

            return null;
        }
    }

    /** Une erreur de la base ferme l'EntityManager ; sinon on oublie ce qui n'a pas été enregistré. */
    private function repartir(): void
    {
        if ($this->em->isOpen()) {
            $this->em->clear();

            return;
        }
        // L'EntityManager injecté partout est un proxy paresseux : il suit cette remise à neuf.
        $this->registre->resetManager();
    }
}
