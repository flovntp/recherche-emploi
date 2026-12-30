<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use App\Candidature\Candidature;
use App\Configuration\CoffreSecrets;
use App\Offre\Offre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Le fil de la discussion, la session de Claude et le sujet dont on parle, en base. Tout texte est masqué (secrets connus) avant d'être conservé. */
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
        $this->etat()->setSessionClaude($session);
        $this->em->flush();
    }

    /** Faux : ce CV adapté (ou son offre) n'existe plus, rien n'est changé. */
    public function poserContexte(int $varianteId): bool
    {
        $variante = $this->chercherVariante('v.id = :id', ['id' => $varianteId]);
        if (null === $variante) {
            return false;
        }
        $this->etat()->poserContexte($variante);
        $this->em->flush();

        return true;
    }

    /** Faux : sujet mal formé, ou offre ou candidature introuvable ; rien n'est changé. */
    public function poserSujet(string $valeur): bool
    {
        $sujet = SujetDiscussion::lire($valeur);
        $contexte = null === $sujet ? null : $this->resoudre($sujet);
        if (null === $contexte) {
            return false;
        }
        $offre = $contexte->offre?->getId();
        // La même offre que celle du CV adapté en contexte : on garde le CV choisi.
        if (null !== $offre && $this->varianteEnContexte()?->getOffre()->getId() === $offre) {
            return true;
        }
        // Une candidature liée à une offre revient à parler de l'offre.
        $this->etat()->poserSujet(null === $offre ? $sujet : SujetDiscussion::offre($offre));
        $this->em->flush();

        return true;
    }

    /** Ce dont on parle, lu maintenant ; null s'il n'y a rien, ou si c'est supprimé entre-temps. */
    public function contexte(): ?ContexteResolu
    {
        $variante = $this->varianteEnContexte();
        if (null !== $variante) {
            return ContexteResolu::offre($variante->getOffre(), $variante);
        }
        $sujet = SujetDiscussion::lire($this->etatEnregistre()?->getSujet() ?? '');

        return null === $sujet ? null : $this->resoudre($sujet);
    }

    public function retirerContexte(): void
    {
        $this->etat()->retirerContexte();
        $this->em->flush();
    }

    /** Le CV adapté dont on parle ; null s'il n'y en a pas, ou s'il a été supprimé entre-temps. */
    public function varianteEnContexte(): ?VarianteCv
    {
        return $this->chercherVariante('s.variante = v AND s.id = :id', ['id' => SessionDiscussion::ID_UNIQUE], ', '.SessionDiscussion::class.' s');
    }

    public function contexteNeuf(): bool
    {
        return $this->etatEnregistre()?->isContexteNeuf() ?? false;
    }

    public function marquerContexteUtilise(): void
    {
        $this->etatEnregistre()?->marquerContexteUtilise();
        $this->em->flush();
    }

    public function contexteEnvoye(): ?string
    {
        return $this->etatEnregistre()?->getContexteEnvoye();
    }

    public function definirContexteEnvoye(?string $empreinte): void
    {
        $this->etat()->setContexteEnvoye($empreinte);
        $this->em->flush();
    }

    /** Nouvelle discussion : fil, session et contexte sont effacés ; ce qui est déjà noté (propositions appliquées) reste noté. */
    public function vider(): void
    {
        $this->em->createQuery('DELETE FROM '.MessageDiscussion::class.' m')->execute();
        $etat = $this->etat();
        $etat->setSessionClaude(null);
        $etat->retirerContexte();
        $etat->setContexteEnvoye(null);
        $this->em->flush();
    }

    /** findOneBy interroge la base : une ligne supprimée n'est pas reprise de la mémoire de Doctrine. */
    private function resoudre(SujetDiscussion $sujet): ?ContexteResolu
    {
        if (null !== $sujet->page) {
            return ContexteResolu::page($sujet->page);
        }
        if (SujetDiscussion::OFFRE === $sujet->type) {
            $offre = $this->em->getRepository(Offre::class)->findOneBy(['id' => $sujet->id]);

            return null === $offre ? null : $this->surOffre($offre);
        }
        $candidature = $this->em->getRepository(Candidature::class)->findOneBy(['id' => $sujet->id]);
        if (null === $candidature) {
            return null;
        }
        $offre = $candidature->getOffre();

        return null === $offre ? ContexteResolu::candidature($candidature) : $this->surOffre($offre);
    }

    /** Le CV adapté est cherché à chaque lecture : celui généré après le choix du sujet est pris. */
    private function surOffre(Offre $offre): ContexteResolu
    {
        return ContexteResolu::offre($offre, $this->em->getRepository(VarianteCv::class)->derniere($offre));
    }

    private function etatEnregistre(): ?SessionDiscussion
    {
        return $this->em->find(SessionDiscussion::class, SessionDiscussion::ID_UNIQUE);
    }

    private function etat(): SessionDiscussion
    {
        $etat = $this->etatEnregistre();
        if (null === $etat) {
            $etat = new SessionDiscussion();
            $this->em->persist($etat);
        }

        return $etat;
    }

    /**
     * La jointure sur l'offre écarte une variante dont l'offre a disparu (SQLite n'applique pas toujours les cascades).
     *
     * @param array<string, int> $parametres
     */
    private function chercherVariante(string $condition, array $parametres, string $autresTables = ''): ?VarianteCv
    {
        return $this->em->createQuery('SELECT v, o FROM '.VarianteCv::class.' v JOIN v.offre o'.$autresTables.' WHERE '.$condition)
            ->setParameters($parametres)
            ->getOneOrNullResult();
    }
}
