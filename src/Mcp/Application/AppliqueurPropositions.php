<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Bibliotheque\ErreurBibliotheque;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\PropositionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Applique (en tout ou en partie) ou annule une proposition en attente. Seule l'appli l'appelle, au clic sur « Confirmer » :
 * cette classe n'est exposée par aucun outil MCP. Une proposition ne se traite qu'une fois (UPDATE conditionnel en base).
 */
#[Autoconfigure(public: true)]
class AppliqueurPropositions
{
    /** @param iterable<ApplicateurAction> $applicateurs */
    public function __construct(
        private readonly PropositionRepository $propositions,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        #[AutowireIterator(ApplicateurAction::ETIQUETTE)]
        private readonly iterable $applicateurs,
    ) {
    }

    /**
     * @param list<int>|null $positions éléments cochés (positions à partir de 0) ; null : tous. Les autres sont écartés.
     *
     * @throws ErreurMcp déjà traitée, aucun élément coché, ou position inconnue
     */
    public function appliquer(PropositionEcriture $proposition, ?array $positions = null): ResultatApplication
    {
        $elements = $proposition->getElements();
        $choisies = $this->positionsChoisies($elements, $positions);
        $this->prendre($proposition, EtatProposition::Appliquee);

        $lignes = [];
        foreach ($elements as $position => $element) {
            $etat = EtatElement::Ecarte;
            $message = null;
            if (in_array($position, $choisies, true)) {
                [$etat, $message] = $this->appliquerElement($element['action'], $element['donnees']);
            }
            $proposition->noterElement($position, $etat, $message);
            $lignes[] = ['position' => $position, 'titre' => $element['titre'], 'etat' => $etat, 'message' => $message];
        }
        $this->em->flush();

        return new ResultatApplication((int) $proposition->getId(), $lignes);
    }

    /** @throws ErreurMcp déjà traitée */
    public function annuler(PropositionEcriture $proposition): void
    {
        $this->prendre($proposition, EtatProposition::Annulee);
        foreach (array_keys($proposition->getElements()) as $position) {
            $proposition->noterElement($position, EtatElement::Ecarte, null);
        }
        $this->em->flush();
    }

    /** @throws ErreurMcp */
    private function prendre(PropositionEcriture $proposition, EtatProposition $etat): void
    {
        if (!$this->propositions->reserver($proposition, $etat, $this->horloge->now())) {
            throw new ErreurMcp('Cette proposition a déjà été traitée : elle ne peut être ni appliquée ni annulée une seconde fois.');
        }
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @param list<int>|null             $positions
     *
     * @return list<int>
     *
     * @throws ErreurMcp
     */
    private function positionsChoisies(array $elements, ?array $positions): array
    {
        $choisies = $positions ?? array_keys($elements);
        foreach ($choisies as $position) {
            if (!is_int($position) || !isset($elements[$position])) {
                throw new ErreurMcp('Élément de proposition inconnu : '.(is_scalar($position) ? $position : '?').'.');
            }
        }
        if ([] === $choisies) {
            throw new ErreurMcp('Aucun élément coché : utilisez l\'annulation pour tout refuser.');
        }

        return array_values(array_unique($choisies));
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array{0: EtatElement, 1: ?string}
     */
    private function appliquerElement(string $action, array $donnees): array
    {
        foreach ($this->applicateurs as $applicateur) {
            if (!$applicateur->supporte($action)) {
                continue;
            }
            try {
                return [EtatElement::Appliquee, $applicateur->appliquer($action, $donnees)];
            } catch (ErreurMcp|ErreurBibliotheque $e) {
                return [EtatElement::Echec, $e->getMessage()];
            } catch (\Throwable) {
                return [EtatElement::Echec, 'Erreur inattendue : cet élément n\'a pas pu être appliqué.'];
            }
        }

        return [EtatElement::Echec, sprintf('Action inconnue : %s.', $action)];
    }
}
