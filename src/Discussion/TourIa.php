<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurAvecMcp;
use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Ia\ReponseConversation;
use App\Mcp\ContexteMcp;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\PropositionRepository;

/**
 * Un tour de parole avec le fournisseur actif : envoi, réponse, puis les propositions que l'IA a déposées pendant le tour
 * (cartes « Je vais noter… »). Claude agit par le serveur MCP de l'appli ; les autres fournisseurs répondent par texte seulement.
 * Tout ce que le tour écrit va dans la conversation où il a commencé ; si elle a été supprimée, la réponse est abandonnée.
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
        private readonly ContexteDiscussion $contexte,
        private readonly Conversations $conversations,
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
        $conversation = $this->conversations->courante();
        $this->conversations->pendant($conversation, fn () => $this->parler($conversation, $message));
    }

    private function parler(SessionDiscussion $conversation, string $message): void
    {
        // Lu avant le tour : une conversation supprimée perd son numéro.
        $id = (int) $conversation->getId();
        $avecTitre = $conversation->estGenerale() && null === $conversation->getTitre();
        $repere = $this->propositions->plusGrandId();
        $this->historique->marquerContexteUtilise();
        try {
            $fournisseur = $this->registre->actif();
            $reponse = $fournisseur instanceof FournisseurAvecMcp
                ? $this->tourMcp($fournisseur, $message, $avecTitre)
                : $this->tourTexte($fournisseur, $message, $avecTitre);
        } catch (ErreurFournisseur $e) {
            if ($this->conversations->existe($id)) {
                $this->historique->ajouter($e->estDelai() ? RoleMessage::Delai : RoleMessage::Erreur, $e->getMessage());
            }

            return;
        }
        $deposees = array_values(array_map(
            static fn (PropositionEcriture $p): int => (int) $p->getId(),
            $this->propositions->deposeesApres($repere, ContexteMcp::ORIGINE_STDIO),
        ));
        if (!$this->conversations->existe($id)) {
            $this->conversations->abandonner($deposees);

            return;
        }
        $this->enregistrer($reponse, $avecTitre, $deposees);
    }

    /** @param list<int> $propositions */
    private function enregistrer(ReponseTour $reponse, bool $avecTitre, array $propositions): void
    {
        if ($reponse->avecSession) {
            $this->historique->definirSession($reponse->session);
            // Seulement après une réponse : un envoi qui échoue sera refait avec le bloc.
            $this->historique->definirContexteEnvoye($reponse->empreinte);
        }
        if ($avecTitre && null !== $reponse->titre) {
            $this->historique->definirTitre($reponse->titre);
        }
        if ('' !== trim($reponse->texte)) {
            $this->historique->ajouter(RoleMessage::Assistant, $reponse->texte);
        }
        foreach ($propositions as $proposition) {
            $this->historique->ajouter(RoleMessage::Proposition, '', $proposition);
        }
    }

    private function tourMcp(FournisseurAvecMcp $fournisseur, string $message, bool $avecTitre): ReponseTour
    {
        $session = $this->historique->session();
        $bloc = $this->blocContexte();
        $empreinte = '' === $bloc ? null : hash('sha256', $bloc);
        $consignes = PromptsDiscussion::CONSIGNES_MCP.($avecTitre ? "\n".PromptsDiscussion::DEMANDE_TITRE : '');
        try {
            $reponse = $this->discuter($fournisseur, $this->avecContexte($message, $bloc, $empreinte, $session), $session, $consignes);
        } catch (ErreurFournisseur $e) {
            if (!$e->estSessionPerdue() || null === $session) {
                throw $e;
            }
            // Claude Code a effacé cette session : une seule reprise, dans une session neuve.
            $envoi = implode("\n\n", array_filter([$bloc, PromptsDiscussion::reprise($this->precedents()), $message]));
            $reponse = $this->discuter($fournisseur, $envoi, null, $consignes);
        }
        [$texte, $titre] = TitreIa::detacher($reponse->texte);

        return new ReponseTour($texte, $titre, true, $reponse->session, $empreinte);
    }

    private function discuter(FournisseurAvecMcp $fournisseur, string $envoi, ?string $session, string $consignes): ReponseConversation
    {
        return $this->configMcp->avec(fn (string $fichier) => $fournisseur->discuter($envoi, $session, $fichier, $consignes));
    }

    /** La session de Claude garde ce qu'elle a reçu : le bloc n'est joint que s'il n'y est pas, son retrait dit une seule fois. */
    private function avecContexte(string $message, string $bloc, ?string $empreinte, ?string $session): string
    {
        $envoye = $this->historique->contexteEnvoye();
        $ajout = match (true) {
            null !== $empreinte => null === $session || $empreinte !== $envoye ? $bloc : '',
            null !== $envoye => ContexteOffre::RETIRE,
            default => '',
        };

        return '' === $ajout ? $message : $ajout."\n\n".$message;
    }

    /** Vide quand la discussion ne porte sur rien. */
    private function blocContexte(): string
    {
        return $this->contexte->bloc($this->historique->contexte());
    }

    private function tourTexte(FournisseurIa $fournisseur, string $message, bool $avecTitre): ReponseTour
    {
        $prompt = PromptsDiscussion::avecHistorique($this->precedents(), $message, $this->blocContexte(), $avecTitre);
        $reponse = $fournisseur->demander($prompt, PromptsDiscussion::SCHEMA_REPONSE);
        [$texte, $titre] = TitreIa::detacher((string) ($reponse['reponse'] ?? ''));

        return new ReponseTour($texte, isset($reponse['titre']) ? (string) $reponse['titre'] : $titre);
    }

    /** @return list<MessageDiscussion> les derniers échanges, sans le nouveau message (déjà dans le fil) */
    private function precedents(): array
    {
        return array_slice($this->historique->recents(self::ECHANGES_RECENTS + 1), 0, -1);
    }
}
