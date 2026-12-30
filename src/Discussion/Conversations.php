<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use App\Candidature\Candidature;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\PropositionEcriture;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Clock;

/**
 * Les conversations et celle qui est courante : la plus haute en « rang » (jamais une date). Une conversation sans message
 * n'est pas listée, et disparaît dès qu'une autre devient courante.
 */
class Conversations
{
    private const TITRE_MAX = 200;

    /** La conversation d'un tour d'IA en cours : ce qu'il écrit y va, même si une autre devient courante. */
    private ?SessionDiscussion $epinglee = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Celle où l'on écrit ; une générale vide est créée s'il n'y en a aucune. */
    public function courante(): SessionDiscussion
    {
        return $this->epingleeSuivie() ?? $this->enTete() ?? $this->rendreCourante(new SessionDiscussion());
    }

    /**
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    public function pendant(SessionDiscussion $c, callable $action): mixed
    {
        $precedente = $this->epinglee;
        $this->epinglee = $c;
        try {
            return $action();
        } finally {
            $this->epinglee = $precedente;
        }
    }

    /** Interroge la base : la conversation a pu être supprimée pendant un tour. */
    public function existe(int $id): bool
    {
        return 0 < (int) $this->em->createQuery('SELECT COUNT(s.id) FROM '.SessionDiscussion::class.' s WHERE s.id = :id')
            ->setParameter('id', $id)->getSingleScalarResult();
    }

    /** Faux : cette conversation n'existe pas. */
    public function ouvrir(int $id): bool
    {
        $conversation = $this->trouver($id);
        if (null === $conversation) {
            return false;
        }
        $this->rendreCourante($conversation);

        return true;
    }

    /** Une page garde ou retrouve une conversation générale ; une offre ou une candidature a la sienne, titrée. */
    public function ouvrirSujet(SujetDiscussion $sujet, string $titre): SessionDiscussion
    {
        if (null !== $sujet->page) {
            $courante = $this->enTete();
            $conversation = $courante?->estGenerale() ? $courante : $this->generaleRecente();
        } else {
            $conversation = $this->plusRecente($this->sujetsEquivalents($sujet));
        }
        $conversation ??= new SessionDiscussion();
        $conversation->poserSujet($sujet);
        if (null === $sujet->page) {
            $conversation->setTitre(mb_substr($titre, 0, self::TITRE_MAX));
        }

        return $this->rendreCourante($conversation);
    }

    /** « Nouvelle discussion » : l'ancienne est rangée, la neuve porte sur le même sujet. */
    public function nouvelle(): void
    {
        $courante = $this->courante();
        if ($this->estVide($courante)) {
            return;
        }
        $neuve = new SessionDiscussion();
        $neuve->reprendreSujet($courante, $this->varianteDe($courante));
        $this->rendreCourante($neuve);
    }

    /** La croix « Ne plus parler de… » : un fil commencé sur une offre ou une candidature reste à elle. */
    public function quitterSujet(): void
    {
        $courante = $this->courante();
        if (!$courante->estGenerale() && !$this->estVide($courante)) {
            $this->rendreCourante(new SessionDiscussion());

            return;
        }
        $courante->retirerContexte();
        $this->em->flush();
    }

    /**
     * Faux : cette conversation n'existe pas. Ce qui est déjà noté reste noté.
     * Supprimer la courante en ouvre une vide, sur la même offre ou candidature : on est sans doute encore sur sa page.
     */
    public function supprimer(int $id): bool
    {
        $conversation = $this->trouver($id);
        if (null === $conversation) {
            return false;
        }
        $suivante = $conversation === $this->enTete() ? new SessionDiscussion() : null;
        if (!$conversation->estGenerale()) {
            $suivante?->reprendreSujet($conversation, $this->varianteDe($conversation));
        }
        // Par Doctrine (pas de cascade fiable sous SQLite) : aucun message en mémoire ne garde une conversation disparue.
        $messages = $this->em->getRepository(MessageDiscussion::class)->findBy(['conversation' => $conversation]);
        $this->abandonner(array_values(array_filter(array_map(static fn (MessageDiscussion $m): ?int => $m->getPropositionId(), $messages))));
        array_map($this->em->remove(...), $messages);
        $this->em->remove($conversation);
        $this->em->flush();
        if (null !== $suivante) {
            $this->rendreCourante($suivante);
        }

        return true;
    }

    /** @return list<SessionDiscussion> celles qui ont un message, la dernière à en avoir reçu un d'abord */
    public function liste(): array
    {
        return array_values($this->em->createQuery(
            'SELECT s, MAX(m.creeLe) AS HIDDEN dernier FROM '.SessionDiscussion::class.' s, '.MessageDiscussion::class.' m'
            .' WHERE m.conversation = s GROUP BY s.id ORDER BY dernier DESC, s.id DESC'
        )->getResult());
    }

    /** La conversation en tête, sans en créer ; null s'il n'y en a aucune. */
    public function enTete(): ?SessionDiscussion
    {
        return $this->em->getRepository(SessionDiscussion::class)->findOneBy([], ['rang' => 'DESC', 'id' => 'DESC']);
    }

    /** La jointure sur l'offre écarte une variante dont l'offre a disparu (SQLite n'applique pas toujours les cascades). */
    public function varianteDe(SessionDiscussion $c): ?VarianteCv
    {
        return $this->em->createQuery('SELECT v, o FROM '.VarianteCv::class.' v JOIN v.offre o, '.SessionDiscussion::class.' s WHERE s.variante = v AND s.id = :id')
            ->setParameter('id', $c->getId())
            ->getOneOrNullResult();
    }

    /**
     * Annule les propositions encore en attente parmi ces numéros (leur carte disparaît avec la conversation).
     *
     * @param list<int> $ids
     */
    public function abandonner(array $ids): void
    {
        // Construit ici : annuler n'a besoin d'aucun applicateur d'écriture.
        $appliqueur = new AppliqueurPropositions($this->em->getRepository(PropositionEcriture::class), $this->em, Clock::get(), []);
        foreach ($ids as $id) {
            $proposition = $this->em->find(PropositionEcriture::class, $id);
            if (null === $proposition) {
                continue;
            }
            $this->em->refresh($proposition);
            try {
                $appliqueur->annuler($proposition);
            } catch (ErreurMcp) {
                // Déjà confirmée ou annulée : elle reste comme elle est.
            }
        }
    }

    /** Relue si Doctrine a été vidé pendant le tour (chaque outil MCP le fait) : l'objet gardé ne serait plus reconnu. */
    private function epingleeSuivie(): ?SessionDiscussion
    {
        if (null !== $this->epinglee && !$this->em->contains($this->epinglee)) {
            $this->epinglee = $this->trouver((int) $this->epinglee->getId()) ?? $this->epinglee;
        }

        return $this->epinglee;
    }

    private function rendreCourante(SessionDiscussion $conversation): SessionDiscussion
    {
        $courante = $this->enTete();
        if ($conversation === $courante) {
            $this->em->flush();

            return $conversation;
        }
        $conversation->setRang(($courante?->getRang() ?? 0) + 1);
        $this->em->persist($conversation);
        $this->em->flush();
        $this->purgerVides($conversation);

        return $conversation;
    }

    private function purgerVides(SessionDiscussion $sauf): void
    {
        $vides = $this->em->createQuery(
            'SELECT s FROM '.SessionDiscussion::class.' s WHERE s.id <> :id'
            .' AND NOT EXISTS (SELECT m.id FROM '.MessageDiscussion::class.' m WHERE m.conversation = s)'
        )->setParameter('id', $sauf->getId())->getResult();
        array_map($this->em->remove(...), $vides);
        $this->em->flush();
    }

    private function estVide(SessionDiscussion $conversation): bool
    {
        return null === $this->em->getRepository(MessageDiscussion::class)->findOneBy(['conversation' => $conversation]);
    }

    /** findOneBy interroge la base : une ligne supprimée n'est pas reprise de la mémoire de Doctrine. */
    private function trouver(int $id): ?SessionDiscussion
    {
        return $this->em->getRepository(SessionDiscussion::class)->findOneBy(['id' => $id]);
    }

    private function generaleRecente(): ?SessionDiscussion
    {
        return $this->em->createQuery('SELECT s FROM '.SessionDiscussion::class.' s WHERE s.sujet IS NULL OR s.sujet LIKE :page ORDER BY s.rang DESC, s.id DESC')
            ->setParameter('page', SujetDiscussion::PAGE.':%')
            ->setMaxResults(1)
            ->getOneOrNullResult();
    }

    /** @param list<string> $sujets */
    private function plusRecente(array $sujets): ?SessionDiscussion
    {
        return $this->em->getRepository(SessionDiscussion::class)->findOneBy(['sujet' => $sujets], ['rang' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * Une conversation commencée sur une candidature suit celle-ci vers l'offre qui lui a été liée depuis.
     *
     * @return list<string>
     */
    private function sujetsEquivalents(SujetDiscussion $sujet): array
    {
        $sujets = [$sujet->versChaine()];
        if (SujetDiscussion::OFFRE !== $sujet->type) {
            return $sujets;
        }
        foreach ($this->em->getRepository(Candidature::class)->findBy(['offre' => $sujet->id]) as $candidature) {
            $sujets[] = SujetDiscussion::CANDIDATURE.':'.$candidature->getId();
        }

        return $sujets;
    }
}
