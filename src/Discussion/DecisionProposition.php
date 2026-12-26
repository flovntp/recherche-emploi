<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\PropositionEcriture;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le clic sur « Confirmer » ou « Annuler » d'une carte : seul chemin de la discussion vers AppliqueurPropositions.
 * La proposition est rechargée juste avant d'être traitée, et seules celles affichées dans le fil peuvent l'être.
 * Un refus (déjà traitée, aucune case cochée) devient une information dans le fil.
 */
class DecisionProposition
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppliqueurPropositions $appliqueur,
        private readonly HistoriqueDiscussion $historique,
    ) {
    }

    /** @param list<int> $positions écritures cochées ; ignoré quand la proposition n'en contient qu'une */
    public function confirmer(int $id, array $positions): void
    {
        $this->decider($id, fn (PropositionEcriture $p) => $this->appliqueur->appliquer(
            $p,
            count($p->getElements()) > 1 ? $positions : null,
        ));
    }

    public function annuler(int $id): void
    {
        $this->decider($id, fn (PropositionEcriture $p) => $this->appliqueur->annuler($p));
    }

    /** @param callable(PropositionEcriture): mixed $action */
    private function decider(int $id, callable $action): void
    {
        $proposition = $this->historique->afficheProposition($id) ? $this->em->find(PropositionEcriture::class, $id) : null;
        if (null === $proposition) {
            $this->historique->ajouter(RoleMessage::Information, 'Cette proposition n\'existe plus dans la discussion.');

            return;
        }
        $this->em->refresh($proposition);
        try {
            $action($proposition);
        } catch (ErreurMcp $e) {
            $this->historique->ajouter(RoleMessage::Information, $e->getMessage());
        }
    }
}
