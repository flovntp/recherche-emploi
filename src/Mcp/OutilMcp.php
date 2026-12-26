<?php

declare(strict_types=1);

namespace App\Mcp;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Marqueur d'une classe qui porte des outils MCP : chaque méthode publique marquée #[McpTool] est exposée au client.
 * Rien d'autre n'est exposé : AppliqueurPropositions n'implémente pas cette interface, aucun outil ne peut donc l'appeler.
 */
#[AutoconfigureTag(OutilMcp::ETIQUETTE)]
#[Autoconfigure(public: true)]
interface OutilMcp
{
    public const ETIQUETTE = 'app.outil_mcp';
}
