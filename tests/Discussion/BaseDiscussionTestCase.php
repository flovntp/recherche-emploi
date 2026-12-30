<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Configuration\CoffreSecrets;
use App\Discussion\ConfigMcpTemporaire;
use App\Discussion\Conversations;
use App\Discussion\ContexteDiscussion;
use App\Discussion\DecisionProposition;
use App\Discussion\DetecteurSecret;
use App\Discussion\Discussion;
use App\Discussion\HistoriqueDiscussion;
use App\Discussion\MessageDiscussion;
use App\Discussion\PanneauDiscussion;
use App\Discussion\RoleMessage;
use App\Discussion\TourIa;
use App\Ia\ExtracteurJson;
use App\Ia\Fournisseur\ClaudeCode;
use App\Ia\FournisseurIa;
use App\Ia\ReglagesIa;
use App\Ia\SortieCommande;
use App\Ia\ValidateurSchema;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\ContexteMcp;
use App\Mcp\Proposition\PropositionEcriture;
use App\Profil\LecteurPdf;
use App\Tests\Mcp\BaseMcpTestCase;
use App\Tests\Support\LanceurFactice;
use App\Tests\Support\Montage;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\MockClock;

/**
 * Base des tests de la discussion : « Claude » est un faux lanceur de processus (aucun vrai appel à `claude`).
 * Pendant un tour, le faux Claude peut appeler les vrais outils MCP (`$effet`), comme le ferait le serveur stdio :
 * les propositions sont alors déposées avec l'origine « mcp-stdio ». Données fictives uniquement (Camille, Acme Exemple).
 */
abstract class BaseDiscussionTestCase extends BaseMcpTestCase
{
    use LitConversations;

    protected const JETON_FICTIF = 'jeton-claude-fictif-a-ne-jamais-afficher';
    protected const SESSION = 'session-fictive-1';

    protected LanceurFactice $lanceur;
    protected Discussion $discussion;
    protected DecisionProposition $decision;
    protected HistoriqueDiscussion $historique;
    protected PanneauDiscussion $panneau;
    protected Conversations $conversations;

    /** @param ?\Closure(): void $effet ce que « Claude » fait pendant le tour (appels d'outils MCP) */
    protected function monter(?\Closure $effet = null, string $reponse = 'Voici ma proposition.'): void
    {
        $this->service(ContexteMcp::class)->definirOrigine(ContexteMcp::ORIGINE_STDIO);
        $this->lanceur = new LanceurFactice(function () use ($effet, $reponse): SortieCommande {
            if (null !== $effet) {
                $effet();
            }

            return $this->enveloppe($reponse);
        });
        $this->assembler($this->claude($this->lanceur));
    }

    protected function enveloppe(string $texte): SortieCommande
    {
        return new SortieCommande(0, (string) json_encode(['type' => 'result', 'is_error' => false, 'result' => $texte, 'session_id' => self::SESSION]), '');
    }

    protected function claude(LanceurFactice $lanceur): ClaudeCode
    {
        return new ClaudeCode($lanceur, new ReglagesIa(Montage::stockReglages('claude')), new ExtracteurJson(), new ValidateurSchema(), 'claude', $this->service(CoffreSecrets::class));
    }

    protected function assembler(FournisseurIa $fournisseur): void
    {
        $coffre = $this->service(CoffreSecrets::class);
        $registre = Montage::registre($fournisseur);
        $this->conversations = new Conversations($this->em);
        $this->historique = new HistoriqueDiscussion($this->em, new MockClock('2026-12-26 10:00:00'), $coffre, $this->conversations);
        $tour = new TourIa($registre, $this->historique, new ConfigMcpTemporaire('/projet/exemple', 'test'), $this->em->getRepository(PropositionEcriture::class), $this->service(ContexteDiscussion::class), $this->conversations);
        $this->discussion = new Discussion($this->historique, $tour, new DetecteurSecret($coffre), new LecteurPdf(), $this->conversations);
        $this->decision = new DecisionProposition($this->em, $this->service(AppliqueurPropositions::class), $this->historique);
        $this->panneau = new PanneauDiscussion($this->historique, $registre, $tour, $this->em, $this->conversations);
    }

    protected function connexionDiscussion(): Connection
    {
        return $this->em->getConnection();
    }

    /** @return list<string> rôles du fil, dans l'ordre */
    protected function roles(): array
    {
        return array_map(static fn (MessageDiscussion $m): string => $m->getRole()->value, $this->historique->messages());
    }

    protected function numeroProposition(): int
    {
        foreach ($this->historique->messages() as $message) {
            if (RoleMessage::Proposition === $message->getRole()) {
                return (int) $message->getPropositionId();
            }
        }
        self::fail('Aucune carte de proposition dans le fil.');
    }

    /** Tout le texte conservé en base par la discussion (messages et session), en clair. */
    protected function texteEnBase(): string
    {
        $connexion = $this->em->getConnection();

        return implode("\n", [
            ...$connexion->fetchFirstColumn('SELECT texte FROM discussion_message'),
            ...$connexion->fetchFirstColumn('SELECT COALESCE(session_claude, \'\') FROM discussion_session'),
        ]);
    }
}
