<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Candidature\Candidature;
use App\Offre\Offre;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce que l'écran de l'historique affiche de chaque conversation. Le nombre de requêtes ne dépend pas du nombre de
 * conversations : dates, premiers messages, offres et candidatures existantes sont lus d'un coup.
 */
class ListeConversations
{
    /** Type de sujet → entité, et route qui l'ouvre. */
    private const LIENS = [
        SujetDiscussion::OFFRE => [Offre::class, 'offre'],
        SujetDiscussion::CANDIDATURE => [Candidature::class, 'suivi_detail'],
    ];

    public function __construct(
        private readonly Conversations $conversations,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return list<array{id: int, titre: string, quand: \DateTimeImmutable, courante: bool, generale: bool, lien: ?array{0: string, 1: int}}> */
    public function donnees(): array
    {
        $conversations = $this->conversations->liste();
        $dates = $this->dates();
        $premiers = $this->premiersMessages();
        $liens = $this->liens($conversations);
        $courante = $this->conversations->enTete();

        return array_map(fn (SessionDiscussion $c): array => [
            'id' => (int) $c->getId(),
            'titre' => $c->titreAffiche($premiers[$c->getId()] ?? null),
            'quand' => $this->em->getConnection()->convertToPHPValue($dates[$c->getId()], Types::DATETIME_IMMUTABLE),
            'courante' => $c === $courante,
            'generale' => $c->estGenerale(),
            'lien' => $liens[$c->getSujet() ?? ''] ?? null,
        ], $conversations);
    }

    /** @return array<int, string> date du dernier message de chaque conversation */
    private function dates(): array
    {
        $lignes = $this->em->createQuery(
            'SELECT IDENTITY(m.conversation) AS conversation, MAX(m.creeLe) AS dernier FROM '.MessageDiscussion::class.' m GROUP BY m.conversation'
        )->getArrayResult();

        return array_column($lignes, 'dernier', 'conversation');
    }

    /** @return array<int, string> premier message écrit par l'utilisateur dans chaque conversation */
    private function premiersMessages(): array
    {
        $lignes = $this->em->createQuery(
            'SELECT IDENTITY(m.conversation) AS conversation, m.texte AS texte FROM '.MessageDiscussion::class.' m WHERE m.id IN ('
            .'SELECT MIN(p.id) FROM '.MessageDiscussion::class.' p WHERE p.role = :role GROUP BY p.conversation)'
        )->setParameter('role', RoleMessage::Utilisateur->value)->getArrayResult();

        return array_column($lignes, 'texte', 'conversation');
    }

    /**
     * @param list<SessionDiscussion> $conversations
     *
     * @return array<string, array{0: string, 1: int}> par sujet, pour ceux qui existent encore
     */
    private function liens(array $conversations): array
    {
        $ids = [];
        foreach ($conversations as $conversation) {
            $sujet = SujetDiscussion::lire($conversation->getSujet() ?? '');
            if (null !== $sujet && null === $sujet->page) {
                $ids[$sujet->type][] = $sujet->id;
            }
        }
        $liens = [];
        foreach ($ids as $type => $numeros) {
            [$classe, $route] = self::LIENS[$type];
            $existants = $this->em->createQuery('SELECT e.id FROM '.$classe.' e WHERE e.id IN (:ids)')
                ->setParameter('ids', $numeros)
                ->getSingleColumnResult();
            foreach ($existants as $id) {
                $liens[$type.':'.$id] = [$route, (int) $id];
            }
        }

        return $liens;
    }
}
