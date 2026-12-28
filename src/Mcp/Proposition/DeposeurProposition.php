<?php

declare(strict_types=1);

namespace App\Mcp\Proposition;

use App\Mcp\ContexteMcp;
use App\Mcp\ErreurMcp;
use App\Mcp\ProtectionSecrets;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Seule écriture des outils MCP : une proposition en attente. Les données du métier ne sont jamais touchées ici. */
class DeposeurProposition
{
    /** Au-delà, l'outil demande de confirmer ou d'annuler d'abord : un client ne peut pas remplir la base de propositions. */
    public const MAX_EN_ATTENTE = 50;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly ContexteMcp $contexte,
        private readonly ProtectionSecrets $protection,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param list<ElementProposition> $elements
     *
     * @throws ErreurMcp aucun élément, trop de propositions en attente, ou une valeur qui ressemble à un secret connu
     */
    public function deposer(TypeProposition $type, array $elements): PropositionEcriture
    {
        if ([] === $elements) {
            throw new ErreurMcp('Aucun changement à proposer.');
        }
        if ($this->em->getRepository(PropositionEcriture::class)->count(['etat' => EtatProposition::EnAttente]) >= self::MAX_EN_ATTENTE) {
            throw new ErreurMcp(sprintf('%d propositions attendent déjà une confirmation dans l\'appli : confirmez-les ou annulez-les avant d\'en proposer d\'autres.', self::MAX_EN_ATTENTE));
        }
        foreach ($elements as $element) {
            $this->protection->verifier(['donnees' => $element->donnees, 'changements' => $element->changements, 'titre' => $element->titre]);
        }
        $proposition = new PropositionEcriture($type, $elements, $this->contexte->origine(), $this->horloge->now());
        $this->em->persist($proposition);
        $this->em->flush();

        return $proposition;
    }

    /**
     * Dépose la proposition et rend la réponse de l'outil.
     *
     * @param list<ElementProposition> $elements
     *
     * @return array<string, mixed>
     */
    public function proposer(TypeProposition $type, array $elements): array
    {
        $proposition = $this->deposer($type, $elements);

        return ResumeProposition::reponse($proposition, $this->adresseConfirmation($proposition));
    }

    /**
     * Une proposition venue de /mcp se confirme sur l'écran « À confirmer » (à l'adresse même que le client a appelée) ;
     * celle de la discussion s'affiche déjà dans son fil.
     */
    private function adresseConfirmation(PropositionEcriture $proposition): ?string
    {
        if (ContexteMcp::ORIGINE_HTTP !== $proposition->getOrigine()) {
            return null;
        }

        return $this->urls->generate('propositions', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
