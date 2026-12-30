<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Bibliotheque\VarianteCv;
use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use App\Mcp\Proposition\PropositionEcriture;
use App\Offre\Offre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Clock;

/** Tout ce que le gabarit du panneau affiche : fil, cartes des propositions, nom du fournisseur et ses limites. */
class PanneauDiscussion
{
    private const FOURNISSEUR_PAR_DEFAUT = 'Claude';

    public function __construct(
        private readonly HistoriqueDiscussion $historique,
        private readonly RegistreFournisseurs $registre,
        private readonly TourIa $tour,
        private readonly EntityManagerInterface $em,
        private readonly Conversations $conversations,
    ) {
    }

    /** @return array{lignes: list<array{message: MessageDiscussion, vue: ?VueProposition}>, fournisseur: string, sansMcp: bool, reessayable: bool, contexte: ?array{libelle: string, offre: ?Offre, variante: ?VarianteCv}, contexteNeuf: bool, conversation: array{id: int, titre: string, generale: bool, vide: bool}} */
    public function donnees(?string $information = null): array
    {
        $messages = $this->historique->messages();
        $conversation = $this->conversation($messages);
        if (null !== $information) {
            // Dernière ligne du fil pour cet affichage seulement : ce message n'est jamais enregistré.
            $messages[] = new MessageDiscussion(RoleMessage::Information, $information, Clock::get()->now());
        }
        $dernier = [] === $messages ? null : $messages[array_key_last($messages)];
        $envoye = $this->historique->dernierMessageUtilisateur();
        $contexte = $this->historique->contexte();

        return [
            'conversation' => $conversation,
            'contexte' => null === $contexte ? null : ['libelle' => $contexte->libelle(), 'offre' => $contexte->offre, 'variante' => $contexte->variante],
            'contexteNeuf' => null !== $contexte && $this->historique->contexteNeuf(),
            'lignes' => array_map(fn (MessageDiscussion $m): array => ['message' => $m, 'vue' => $this->vue($m)], $messages),
            'fournisseur' => $this->nomFournisseur(),
            'sansMcp' => $this->fournisseurSansMcp(),
            'reessayable' => null !== $dernier && $dernier->getRole()->estErreur() && RoleMessage::Utilisateur === $envoye?->getRole(),
        ];
    }

    /**
     * @param list<MessageDiscussion> $messages
     *
     * @return array{id: int, titre: string, generale: bool, vide: bool}
     */
    private function conversation(array $messages): array
    {
        $courante = $this->conversations->courante();
        $premier = null;
        foreach ($messages as $message) {
            if (RoleMessage::Utilisateur === $message->getRole()) {
                $premier = $message->getTexte();
                break;
            }
        }

        return ['id' => (int) $courante->getId(), 'titre' => $courante->titreAffiche($premier), 'generale' => $courante->estGenerale(), 'vide' => [] === $messages];
    }

    public function nomFournisseur(): string
    {
        try {
            return $this->registre->actif()->nom();
        } catch (ErreurFournisseur) {
            return self::FOURNISSEUR_PAR_DEFAUT;
        }
    }

    /** Un fournisseur est choisi et il ne sait pas proposer d'écriture : à dire dans l'interface. */
    private function fournisseurSansMcp(): bool
    {
        try {
            $this->registre->actif();
        } catch (ErreurFournisseur) {
            return false;
        }

        return !$this->tour->agitParMcp();
    }

    private function vue(MessageDiscussion $message): ?VueProposition
    {
        if (RoleMessage::Proposition !== $message->getRole() || null === $message->getPropositionId()) {
            return null;
        }
        $proposition = $this->em->find(PropositionEcriture::class, $message->getPropositionId());
        if (null !== $proposition) {
            $this->em->refresh($proposition);
        }

        return null === $proposition ? null : VueProposition::depuis($proposition);
    }
}
