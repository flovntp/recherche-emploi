<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Bibliotheque\ErreurBibliotheque;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Psr\Log\LoggerInterface;

/**
 * Enveloppe commune des outils : exécute l'action, rend un texte (JSON compact pour un tableau) passé par le masque des secrets,
 * et convertit toute erreur en message explicite, masqué lui aussi. Une erreur inattendue ne montre aucun détail.
 */
class ReponseOutil
{
    public const ERREUR_INATTENDUE = 'Erreur interne : l\'opération n\'a pas pu aboutir. Rien n\'a été modifié.';

    public function __construct(
        private readonly ProtectionSecrets $protection,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(): (string|array<mixed>) $action
     *
     * @throws ToolCallException
     */
    public function executer(callable $action): string
    {
        // Un processus stdio dure longtemps : les entités gardées en mémoire ne doivent pas masquer ce que l'appli a changé entre deux appels.
        $this->em->clear();
        try {
            $resultat = $action();
        } catch (ErreurMcp|ErreurBibliotheque $e) {
            throw new ToolCallException($this->protection->masquer($e->getMessage()));
        } catch (\Throwable $e) {
            $this->logger->error('Outil MCP en échec : '.$this->protection->masquer($e::class.' '.$e->getMessage()));

            throw new ToolCallException(self::ERREUR_INATTENDUE);
        }

        return $this->protection->masquer(is_array($resultat) ? self::json($resultat) : $resultat);
    }

    /** @param array<mixed> $donnees */
    public static function json(array $donnees): string
    {
        return json_encode($donnees, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);
    }
}
