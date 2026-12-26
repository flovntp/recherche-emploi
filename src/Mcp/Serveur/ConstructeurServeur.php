<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use App\Mcp\OutilMcp;
use Mcp\Server\Server;
use Mcp\Server\Capability\Attribute\McpTool;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Le serveur MCP de l'appli : une seule configuration, réutilisée par le transport stdio (discussion dans l'appli)
 * et par le transport HTTP (/mcp). Les outils sont les méthodes #[McpTool] des services OutilMcp, et rien d'autre.
 *
 * Aucune session n'est ouverte : chaque requête HTTP est complète en elle-même (voir McpController).
 */
#[Autoconfigure(public: true)]
class ConstructeurServeur
{
    public const NOM = 'vntp-emploi';
    public const VERSION = '1.0.0';
    private const INSTRUCTIONS = 'Outils de VNTP Emploi, appli de recherche d\'emploi d\'une seule personne. '
        .'Les outils lister_*, lire_*, chercher_*, relances_dues et tableau_de_bord lisent. '
        .'Les outils proposer_* ne modifient RIEN : ils déposent une proposition (rendue avec son numéro et un résumé « ancien → nouveau ») '
        .'que l\'utilisateur confirme ou refuse dans l\'appli. Dites-lui ce que vous proposez et qu\'il doit confirmer dans l\'appli. '
        .'Les clés et jetons ne se saisissent jamais ici : ils se règlent dans Réglages.';

    /** @param iterable<OutilMcp> $outils */
    public function __construct(
        #[AutowireIterator(OutilMcp::ETIQUETTE)]
        private readonly iterable $outils,
    ) {
    }

    public function construire(): Server
    {
        $constructeur = Server::builder()->setServerInfo(self::NOM, self::VERSION, 'Suivi de recherche d\'emploi')->setInstructions(self::INSTRUCTIONS);
        foreach ($this->declarations() as [$outil, $methode, $declaration]) {
            $constructeur->addTool([$outil, $methode], $declaration->name, $declaration->title, $declaration->description, $declaration->annotations);
        }

        return $constructeur->build();
    }

    /** @return list<string> noms des outils exposés, triés */
    public function noms(): array
    {
        $noms = array_map(static fn (array $d): string => (string) $d[2]->name, $this->declarations());
        sort($noms);

        return $noms;
    }

    /** @return list<array{0: OutilMcp, 1: string, 2: McpTool}> */
    private function declarations(): array
    {
        $declarations = [];
        foreach ($this->outils as $outil) {
            foreach ((new \ReflectionObject($outil))->getMethods(\ReflectionMethod::IS_PUBLIC) as $methode) {
                foreach ($methode->getAttributes(McpTool::class) as $attribut) {
                    $declarations[] = [$outil, $methode->getName(), $attribut->newInstance()];
                }
            }
        }

        return $declarations;
    }
}
