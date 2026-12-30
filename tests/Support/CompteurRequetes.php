<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Connection as ConnexionPilote;
use Doctrine\DBAL\Logging\Connection as ConnexionJournalisee;
use Psr\Log\AbstractLogger;

/**
 * Compte les requêtes SQL envoyées par une connexion déjà ouverte (base en mémoire des tests) : la connexion du pilote est
 * enveloppée dans celle qui journalise de DBAL. Sert à vérifier qu'un écran ne fait pas une requête par ligne.
 */
final class CompteurRequetes extends AbstractLogger
{
    private int $total = 0;

    public static function installerSur(Connection $connexion): self
    {
        $compteur = new self();
        $connexion->getNativeConnection();
        $propriete = new \ReflectionProperty(Connection::class, '_conn');
        $pilote = $propriete->getValue($connexion);
        \assert($pilote instanceof ConnexionPilote);
        $propriete->setValue($connexion, new ConnexionJournalisee($pilote, $compteur));

        return $compteur;
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (str_starts_with((string) $message, 'Executing')) {
            ++$this->total;
        }
    }

    public function total(): int
    {
        return $this->total;
    }

    /** Le nombre de requêtes faites par cette action. */
    public function pendant(\Closure $action): int
    {
        $avant = $this->total;
        $action();

        return $this->total - $avant;
    }
}
