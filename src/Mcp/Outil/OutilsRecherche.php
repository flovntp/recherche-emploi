<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Mcp\OutilMcp;
use App\Mcp\Preparation\PreparateurRecherche;
use App\Mcp\Proposition\DeposeurProposition;
use App\Mcp\Proposition\TypeProposition;
use App\Mcp\ReponseOutil;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;

/** Outils des recherches enregistrées (la veille d'offres) : lecture, et proposition de création ou de modification. */
class OutilsRecherche implements OutilMcp
{
    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly RechercheRepository $recherches,
        private readonly PreparateurRecherche $preparateur,
        private readonly DeposeurProposition $depot,
    ) {
    }

    #[McpTool(name: 'lister_recherches', description: 'Liste les recherches d\'offres enregistrées : numéro, intitulés, full remote ou ville + rayon, active ou non, dernière exécution.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listerRecherches(): string
    {
        return $this->reponse->executer(fn (): array => [
            'recherches' => array_map(static fn (Recherche $r): array => [
                'id' => $r->getId(),
                'intitules' => $r->getIntitules(),
                'remote' => $r->isRemote(),
                'ville' => $r->getVille(),
                'rayon_km' => $r->getRayonKm(),
                'active' => $r->isActive(),
                'derniere_execution' => $r->getDerniereExecution()?->format('Y-m-d H:i'),
                'dernieres_nouvelles' => $r->getDernieresNouvelles(),
                'derniere_erreur' => $r->getDerniereErreur(),
            ], $this->recherches->toutes()),
        ]);
    }

    /**
     * @param int|null          $id        numéro de la recherche à modifier (voir lister_recherches) ; absent : crée une recherche
     * @param list<string>|null $intitules intitulés de poste cherchés, reliés par « ou » (obligatoires à la création) ; plusieurs postes = plusieurs éléments de cette liste, dans une seule recherche
     * @param bool|null         $remote    true : full remote (défaut à la création) ; false : ville + rayon
     * @param string|null       $ville     ville, obligatoire si remote vaut false
     * @param int|null          $rayon_km  rayon autour de la ville, de 1 à 500 km
     * @param bool|null         $active    false pour mettre la recherche en pause
     */
    #[McpTool(name: 'proposer_recherche', description: 'Propose de créer une recherche d\'offres (sans « id ») ou de modifier une recherche existante (avec « id »). Plusieurs postes demandés ensemble vont dans UNE seule recherche (liste « intitules »), jamais une recherche par poste. Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerRecherche(
        ?int $id = null,
        #[Schema(items: ['type' => 'string'])]
        ?array $intitules = null,
        ?bool $remote = null,
        ?string $ville = null,
        ?int $rayon_km = null,
        ?bool $active = null,
    ): string {
        $demande = compact('intitules', 'remote', 'ville', 'rayon_km', 'active');

        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::Recherche,
            [$this->preparateur->preparer($id, $demande)],
        ));
    }
}
