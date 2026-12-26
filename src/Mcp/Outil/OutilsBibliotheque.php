<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Bibliotheque\Metier;
use App\Bibliotheque\MetierRepository;
use App\Bibliotheque\VarianteCv;
use App\Mcp\OutilMcp;
use App\Mcp\Preparation\PreparateurMetier;
use App\Mcp\Proposition\DeposeurProposition;
use App\Mcp\Proposition\TypeProposition;
use App\Mcp\ReponseOutil;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;

/** Bibliothèque de CV : lecture des métiers et variantes (sans contenu de PDF), et proposition de nouveau métier. */
class OutilsBibliotheque implements OutilMcp
{
    private const DATE_HEURE = 'Y-m-d H:i';

    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly MetierRepository $metiers,
        private readonly PreparateurMetier $preparateur,
        private readonly DeposeurProposition $depot,
    ) {
    }

    #[McpTool(name: 'lister_bibliotheque', description: 'Liste les métiers de la bibliothèque de CV et, pour chacun, ses variantes par offre (offre visée, langue, date). Ne rend jamais le contenu des CV ni des PDF.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listerBibliotheque(): string
    {
        return $this->reponse->executer(fn (): array => [
            'metiers' => array_map(static fn (Metier $m): array => [
                'id' => $m->getId(),
                'libelle' => $m->getLibelle(),
                'cv_de_base' => $m->aUnCvDeBase(),
                'mis_a_jour_le' => $m->getMajLe()?->format(self::DATE_HEURE),
                'variantes' => array_map(static fn (VarianteCv $v): array => [
                    'id' => $v->getId(),
                    'offre_id' => $v->getOffre()->getId(),
                    'offre' => $v->getOffre()->getIntitule(),
                    'entreprise' => $v->getOffre()->getEntreprise(),
                    'langue' => $v->getLangue(),
                    'creee_le' => $v->getCreeLe()->format(self::DATE_HEURE),
                ], array_values($m->getVariantes()->toArray())),
            ], $this->metiers->tous()),
        ]);
    }

    /** @param string $libelle nom du métier visé, par exemple « Architecte IA » (200 caractères au plus, pas de doublon) */
    #[McpTool(name: 'proposer_metier', description: 'Propose de créer un métier dans la bibliothèque de CV. Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli, qui génère alors le CV de base.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerMetier(string $libelle): string
    {
        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::Metier,
            [$this->preparateur->creation($libelle)],
        ));
    }
}
