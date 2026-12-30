<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use Doctrine\DBAL\Connection;

/**
 * Lit et écrit les conversations en SQL, d'après le contrat (discussion_session : titre, rang, sujet…, discussion_message : conversation_id),
 * sans dépendre du code testé. La courante est celle dont le rang est le plus grand (puis l'identifiant).
 */
trait LitConversations
{
    private const DATE_MESSAGE = '2026-12-27 10:00:00';

    abstract protected function connexionDiscussion(): Connection;

    /** @return list<array<string, mixed>> la courante d'abord */
    protected function conversationsEnBase(): array
    {
        return $this->connexionDiscussion()->fetchAllAssociative('SELECT * FROM discussion_session ORDER BY rang DESC, id DESC');
    }

    /** @return array<string, mixed> */
    protected function ligneCourante(): array
    {
        $lignes = $this->conversationsEnBase();
        self::assertNotSame([], $lignes, 'une conversation courante existe');

        return $lignes[0];
    }

    protected function idCourante(): int
    {
        return (int) $this->ligneCourante()['id'];
    }

    protected function nombreDeConversations(): int
    {
        return count($this->conversationsEnBase());
    }

    /** @return list<string> les textes des messages de cette conversation, du plus ancien au plus récent */
    protected function textesDe(int $conversation): array
    {
        return array_map('strval', $this->connexionDiscussion()->fetchFirstColumn('SELECT texte FROM discussion_message WHERE conversation_id = ? ORDER BY id', [$conversation]));
    }

    /** @return list<string> les rôles des messages de cette conversation */
    protected function rolesDe(int $conversation): array
    {
        return array_map('strval', $this->connexionDiscussion()->fetchFirstColumn('SELECT role FROM discussion_message WHERE conversation_id = ? ORDER BY id', [$conversation]));
    }

    protected function nombreDeMessagesTotal(): int
    {
        return (int) $this->connexionDiscussion()->fetchOne('SELECT COUNT(*) FROM discussion_message');
    }

    protected function sujetDe(int $conversation): ?string
    {
        $sujet = $this->connexionDiscussion()->fetchOne('SELECT sujet FROM discussion_session WHERE id = ?', [$conversation]);

        return false === $sujet || null === $sujet ? null : (string) $sujet;
    }

    protected function titreDe(int $conversation): ?string
    {
        $titre = $this->connexionDiscussion()->fetchOne('SELECT titre FROM discussion_session WHERE id = ?', [$conversation]);

        return false === $titre || null === $titre ? null : (string) $titre;
    }

    protected function insererConversation(?string $titre, int $rang, ?string $sujet = null, ?string $session = null): int
    {
        $connexion = $this->connexionDiscussion();
        $connexion->executeStatement('INSERT INTO discussion_session (titre, rang, sujet, session_claude, contexte_neuf) VALUES (?, ?, ?, ?, 0)', [$titre, $rang, $sujet, $session]);

        return (int) $connexion->lastInsertId();
    }

    protected function insererMessage(int $conversation, string $role, string $texte, string $date = self::DATE_MESSAGE): int
    {
        $connexion = $this->connexionDiscussion();
        $connexion->executeStatement('INSERT INTO discussion_message (role, texte, cree_le, conversation_id) VALUES (?, ?, ?, ?)', [$role, $texte, $date, $conversation]);

        return (int) $connexion->lastInsertId();
    }

    /** Une conversation avec un échange déjà fait (un message de l'utilisateur et une réponse). */
    protected function conversationAvecEchange(?string $titre, int $rang, ?string $sujet = null, ?string $session = null, string $date = self::DATE_MESSAGE): int
    {
        $id = $this->insererConversation($titre, $rang, $sujet, $session);
        $this->insererMessage($id, 'utilisateur', 'Question de Camille', $date);
        $this->insererMessage($id, 'assistant', 'Réponse pour Camille', $date);

        return $id;
    }
}
