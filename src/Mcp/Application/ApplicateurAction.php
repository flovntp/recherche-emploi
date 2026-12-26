<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Applique un élément de proposition en appelant les services métier existants (jamais l'inverse : aucun outil MCP n'y accède). */
#[AutoconfigureTag(ApplicateurAction::ETIQUETTE)]
interface ApplicateurAction
{
    public const ETIQUETTE = 'app.applicateur_action';

    public function supporte(string $action): bool;

    /**
     * @param array<string, mixed> $donnees déjà validées au dépôt de la proposition
     *
     * @return string ce qui a été fait, en une phrase
     *
     * @throws \App\Mcp\ErreurMcp la donnée visée n'existe plus ou n'est plus valable
     */
    public function appliquer(string $action, array $donnees): string;
}
