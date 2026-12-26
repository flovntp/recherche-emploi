<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Configuration\CoffreSecrets;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Le fil de la discussion et la session de Claude, en base. Tout texte est masqué (secrets connus) avant d'être conservé. */
class HistoriqueDiscussion
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly CoffreSecrets $coffre,
    ) {
    }

    public function ajouter(RoleMessage $role, string $texte, ?int $propositionId = null): MessageDiscussion
    {
        $message = new MessageDiscussion($role, $this->coffre->masquer($texte), $this->horloge->now(), $propositionId);
        $this->em->persist($message);
        $this->em->flush();

        return $message;
    }

    /** @return list<MessageDiscussion> du plus ancien au plus récent */
    public function messages(): array
    {
        return array_values($this->em->getRepository(MessageDiscussion::class)->findBy([], ['id' => 'ASC']));
    }

    /** @return list<MessageDiscussion> les $nombre derniers échanges (utilisateur, CV, assistant), du plus ancien au plus récent */
    public function recents(int $nombre): array
    {
        $echanges = array_filter($this->messages(), static fn (MessageDiscussion $m): bool => in_array($m->getRole(), [RoleMessage::Utilisateur, RoleMessage::Cv, RoleMessage::Assistant], true));

        return array_slice(array_values($echanges), -$nombre);
    }

    public function dernierMessageUtilisateur(): ?MessageDiscussion
    {
        foreach (array_reverse($this->messages()) as $message) {
            if (RoleMessage::Utilisateur === $message->getRole() || RoleMessage::Cv === $message->getRole()) {
                return $message;
            }
        }

        return null;
    }

    public function afficheProposition(int $id): bool
    {
        return null !== $this->em->getRepository(MessageDiscussion::class)->findOneBy(['role' => RoleMessage::Proposition, 'propositionId' => $id]);
    }

    /** Retire les erreurs qui terminent le fil : « Réessayer » ou un nouveau message les remplace. */
    public function retirerErreursFinales(): void
    {
        foreach (array_reverse($this->messages()) as $message) {
            if (!$message->getRole()->estErreur()) {
                break;
            }
            $this->em->remove($message);
        }
        $this->em->flush();
    }

    public function session(): ?string
    {
        return $this->em->find(SessionDiscussion::class, SessionDiscussion::ID_UNIQUE)?->getSessionClaude();
    }

    public function definirSession(?string $session): void
    {
        $etat = $this->em->find(SessionDiscussion::class, SessionDiscussion::ID_UNIQUE);
        if (null === $etat) {
            $etat = new SessionDiscussion();
            $this->em->persist($etat);
        }
        $etat->setSessionClaude($session);
        $this->em->flush();
    }

    /** Nouvelle discussion : le fil et la session sont effacés ; ce qui est déjà noté (propositions appliquées) reste noté. */
    public function vider(): void
    {
        $this->em->createQuery('DELETE FROM '.MessageDiscussion::class.' m')->execute();
        $this->definirSession(null);
    }
}
