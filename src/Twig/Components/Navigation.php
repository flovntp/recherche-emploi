<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Mcp\ContexteMcp;
use App\Mcp\Proposition\PropositionRepository;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Navigation principale : onglets en bas sur mobile, barre latérale au-delà.
 * Les chemins sont écrits en dur ; /suivi et /tableau-de-bord sont servis par SuiviController et TableauDeBordController.
 */
#[AsTwigComponent]
final class Navigation
{
    private const CHEMIN_A_CONFIRMER = '/propositions';

    /** Entrées visibles dans la barre (zone « principal ») ou derrière « Plus » (zone « plus »). */
    private const ENTREES = [
        ['libelle' => 'À confirmer', 'court' => 'À confirmer', 'chemin' => self::CHEMIN_A_CONFIRMER, 'icone' => 'lucide:inbox', 'plus' => true],
        ['libelle' => 'Offres', 'court' => 'Offres', 'chemin' => '/offres', 'icone' => 'lucide:briefcase', 'plus' => false],
        ['libelle' => 'Recherches', 'court' => 'Recherches', 'chemin' => '/recherches', 'icone' => 'lucide:search', 'plus' => false],
        ['libelle' => 'Suivi', 'court' => 'Suivi', 'chemin' => '/suivi', 'icone' => 'lucide:list-checks', 'plus' => false],
        ['libelle' => 'Tableau de bord', 'court' => 'Tableau', 'chemin' => '/tableau-de-bord', 'icone' => 'lucide:chart-column', 'plus' => false],
        ['libelle' => 'CV', 'court' => 'CV', 'chemin' => '/bibliotheque', 'icone' => 'lucide:folder', 'plus' => false],
        ['libelle' => 'Favoris', 'court' => 'Favoris', 'chemin' => '/favoris', 'icone' => 'lucide:heart', 'plus' => true],
        ['libelle' => 'Événements', 'court' => 'Événements', 'chemin' => '/evenements', 'icone' => 'lucide:calendar', 'plus' => true],
        ['libelle' => 'Profil', 'court' => 'Profil', 'chemin' => '/profil', 'icone' => 'lucide:user', 'plus' => true],
        ['libelle' => 'Réglages', 'court' => 'Réglages', 'chemin' => '/reglages', 'icone' => 'lucide:settings', 'plus' => true],
    ];

    private ?int $aConfirmer = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly PropositionRepository $propositions,
    ) {
    }

    /** @return list<array{libelle: string, court: string, chemin: string, icone: string, plus: bool, actif: bool, compte: int}> */
    public function entrees(): array
    {
        $courant = $this->requestStack->getCurrentRequest()?->getPathInfo() ?? '/';

        return array_map(
            fn (array $entree): array => $entree + [
                'actif' => $courant === $entree['chemin'] || str_starts_with($courant, $entree['chemin'].'/'),
                'compte' => self::CHEMIN_A_CONFIRMER === $entree['chemin'] ? $this->aConfirmer() : 0,
            ],
            self::ENTREES,
        );
    }

    /** Propositions de Claude en attente : une seule requête par page, et la navigation reste affichée si la base ne répond pas. */
    public function aConfirmer(): int
    {
        try {
            return $this->aConfirmer ??= $this->propositions->nombreEnAttenteDe(ContexteMcp::ORIGINE_HTTP);
        } catch (DbalException) {
            return $this->aConfirmer = 0;
        }
    }

    public function plusActif(): bool
    {
        foreach ($this->entrees() as $entree) {
            if ($entree['plus'] && $entree['actif']) {
                return true;
            }
        }

        return false;
    }
}
