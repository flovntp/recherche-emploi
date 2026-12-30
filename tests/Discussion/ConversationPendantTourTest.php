<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\RoleMessage;
use App\Discussion\SessionDiscussion;
use App\Ia\ErreurFournisseur;

/** R10 : un tour d'IA écrit dans la conversation où il a commencé, même si une autre devient courante ; si elle est supprimée, il s'abandonne. */
final class ConversationPendantTourTest extends BaseDiscussionTestCase
{
    /** La conversation courante au départ, avec un message. */
    private int $premiere = 0;
    /** Une conversation plus ancienne, avec un échange. */
    private int $autre = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->autre = $this->conversationAvecEchange('Profil de Camille', 5);
        $this->premiere = $this->insererConversation(null, 10);
        $this->insererMessage($this->premiere, 'assistant', 'Début du fil.');
    }

    private function sessionClaudeDe(int $conversation): ?string
    {
        $session = $this->em->getConnection()->fetchOne('SELECT session_claude FROM discussion_session WHERE id = ?', [$conversation]);

        return false === $session || null === $session ? null : (string) $session;
    }

    private function nombreDeLignesDeSession(int $conversation): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM discussion_session WHERE id = ?', [$conversation]);
    }

    public function testLaReponseVaDansLaConversationOuLeTourACommenceMemeSiUneAutreEstOuverteEntreTemps(): void
    {
        $this->monter(function (): void {
            $this->conversations->ouvrir($this->autre);
        }, "<titre>Relances Acme Exemple</titre>\nVoici ma réponse.");

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame(['assistant', 'utilisateur', 'assistant'], $this->rolesDe($this->premiere));
        self::assertStringContainsString('Voici ma réponse.', $this->textesDe($this->premiere)[2]);
        self::assertSame(self::SESSION, $this->sessionClaudeDe($this->premiere));
        self::assertSame('Relances Acme Exemple', $this->titreDe($this->premiere));
        self::assertSame(['Question de Camille', 'Réponse pour Camille'], $this->textesDe($this->autre), 'l\'autre conversation n\'a rien reçu');
        self::assertNull($this->sessionClaudeDe($this->autre));
        self::assertSame('Profil de Camille', $this->titreDe($this->autre));
        self::assertSame($this->autre, $this->idCourante(), 'l\'autre est bien devenue la courante');
    }

    public function testUneErreurDeLIAVaAussiDansLaConversationDeDepart(): void
    {
        $this->monter(function (): void {
            $this->conversations->ouvrir($this->autre);
            throw ErreurFournisseur::delaiDepasse('Claude Code', 180);
        });

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame(['assistant', 'utilisateur', 'delai'], $this->rolesDe($this->premiere));
        self::assertSame(['utilisateur', 'assistant'], $this->rolesDe($this->autre));
    }

    public function testUneConversationSupprimeeEnCoursDeTourAbandonneLaReponseSansErreur(): void
    {
        $this->monter(function (): void {
            $this->conversations->supprimer($this->premiere);
        });

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame(0, $this->nombreDeLignesDeSession($this->premiere));
        self::assertSame(2, $this->nombreDeMessagesTotal(), 'seule l\'autre conversation garde ses messages');
        self::assertSame(['Question de Camille', 'Réponse pour Camille'], $this->textesDe($this->autre));
        self::assertNotContains('erreur', array_map('strval', $this->em->getConnection()->fetchFirstColumn('SELECT role FROM discussion_message')));
    }

    public function testPendantEcritDansLaConversationDonneeSansChangerLaCourante(): void
    {
        $session = $this->em->find(SessionDiscussion::class, $this->autre);
        self::assertNotNull($session);
        $this->monter();

        $this->conversations->pendant($session, fn () => $this->historique->ajouter(RoleMessage::Assistant, 'Écrit pendant le tour.'));

        self::assertSame('Écrit pendant le tour.', $this->textesDe($this->autre)[2]);
        self::assertSame(['Début du fil.'], $this->textesDe($this->premiere));
        self::assertSame($this->premiere, $this->idCourante());
    }
}
