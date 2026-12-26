<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurAvecMcp;
use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Mcp\ContexteMcp;
use App\Mcp\Proposition\PropositionRepository;

/**
 * Un tour de parole avec le fournisseur actif : envoi, réponse, puis les propositions que l'IA a déposées pendant le tour
 * (cartes « Je vais noter… »). Claude agit par le serveur MCP de l'appli ; les autres fournisseurs répondent par texte seulement.
 * Une erreur du fournisseur devient une ligne d'erreur du fil, le message de l'utilisateur étant gardé pour « Réessayer ».
 */
class TourIa
{
    private const ECHANGES_RECENTS = 12;

    public function __construct(
        private readonly RegistreFournisseurs $registre,
        private readonly HistoriqueDiscussion $historique,
        private readonly ConfigMcpTemporaire $configMcp,
        private readonly PropositionRepository $propositions,
    ) {
    }

    /** Le fournisseur actif sait-il proposer des écritures (MCP) ? Faux : il répond seulement. */
    public function agitParMcp(): bool
    {
        try {
            return $this->registre->actif() instanceof FournisseurAvecMcp;
        } catch (ErreurFournisseur) {
            return false;
        }
    }

    public function jouer(string $message): void
    {
        $repere = $this->propositions->plusGrandId();
        try {
            $fournisseur = $this->registre->actif();
            $texte = $fournisseur instanceof FournisseurAvecMcp ? $this->tourMcp($fournisseur, $message) : $this->tourTexte($fournisseur, $message);
        } catch (ErreurFournisseur $e) {
            $this->historique->ajouter($e->estDelai() ? RoleMessage::Delai : RoleMessage::Erreur, $e->getMessage());

            return;
        }
        if ('' !== trim($texte)) {
            $this->historique->ajouter(RoleMessage::Assistant, $texte);
        }
        foreach ($this->propositions->deposeesApres($repere, ContexteMcp::ORIGINE_STDIO) as $proposition) {
            $this->historique->ajouter(RoleMessage::Proposition, '', $proposition->getId());
        }
    }

    private function tourMcp(FournisseurAvecMcp $fournisseur, string $message): string
    {
        $reponse = $this->configMcp->avec(fn (string $fichier) => $fournisseur->discuter(
            $message,
            $this->historique->session(),
            $fichier,
            PromptsDiscussion::CONSIGNES_MCP,
        ));
        $this->historique->definirSession($reponse->session);

        return $reponse->texte;
    }

    private function tourTexte(FournisseurIa $fournisseur, string $message): string
    {
        // Le nouveau message est déjà dans le fil : il est exclu de l'historique envoyé pour ne pas figurer deux fois.
        $recents = array_slice($this->historique->recents(self::ECHANGES_RECENTS + 1), 0, -1);
        $reponse = $fournisseur->demander(PromptsDiscussion::avecHistorique($recents, $message), PromptsDiscussion::SCHEMA_REPONSE);

        return (string) ($reponse['reponse'] ?? '');
    }
}
