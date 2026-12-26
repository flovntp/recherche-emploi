<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Fournisseur qui sait converser en agissant par un serveur MCP (aujourd'hui : Claude Code).
 * Les autres fournisseurs répondent par texte seulement, sans outils : ils ne peuvent proposer aucune écriture.
 */
interface FournisseurAvecMcp extends FournisseurIa
{
    /**
     * @param ?string $session    identifiant de la session à reprendre, ou null pour une nouvelle discussion
     * @param string  $fichierMcp chemin du fichier de configuration MCP (supprimé par l'appelant)
     * @param string  $consignes  consignes ajoutées au système (rôle, règles de confirmation)
     *
     * @throws ErreurFournisseur
     */
    public function discuter(string $message, ?string $session, string $fichierMcp, string $consignes): ReponseConversation;
}
