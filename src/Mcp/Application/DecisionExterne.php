<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Mcp\ContexteMcp;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\PropositionEcriture;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le clic sur « Confirmer » ou « Annuler » de l'écran « À confirmer » : seules les propositions d'un client branché
 * de l'extérieur (/mcp) se traitent ici, celles de la discussion restent dans son fil (voir DecisionProposition).
 * La proposition est rechargée juste avant d'être traitée ; une ErreurMcp porte un message affichable.
 */
class DecisionExterne
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppliqueurPropositions $appliqueur,
    ) {
    }

    /**
     * @param list<int> $positions écritures cochées ; ignoré quand la proposition n'en contient qu'une
     *
     * @throws ErreurMcp inconnue, d'une autre origine, déjà traitée ou rien de coché
     */
    public function confirmer(int $id, array $positions): ResultatApplication
    {
        $proposition = $this->trouver($id);

        return $this->appliqueur->appliquer($proposition, count($proposition->getElements()) > 1 ? $positions : null);
    }

    /** @throws ErreurMcp inconnue, d'une autre origine ou déjà traitée */
    public function annuler(int $id): void
    {
        $this->appliqueur->annuler($this->trouver($id));
    }

    /** @throws ErreurMcp */
    private function trouver(int $id): PropositionEcriture
    {
        $proposition = $this->em->find(PropositionEcriture::class, $id);
        if (null === $proposition || ContexteMcp::ORIGINE_HTTP !== $proposition->getOrigine()) {
            throw new ErreurMcp('Cette proposition n\'existe pas ou ne se confirme pas sur cet écran.');
        }
        $this->em->refresh($proposition);

        return $proposition;
    }
}
