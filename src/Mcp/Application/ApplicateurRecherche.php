<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Mcp\ErreurMcp;
use App\Mcp\Preparation\ChampsRecherche;
use App\Mcp\Proposition\Action;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Crée ou modifie une recherche enregistrée (les éléments « recherche.* »). */
class ApplicateurRecherche implements ApplicateurAction
{
    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function supporte(string $action): bool
    {
        return str_starts_with($action, 'recherche.');
    }

    public function appliquer(string $action, array $donnees): string
    {
        $champs = (array) ($donnees['champs'] ?? []);
        if (Action::RECHERCHE_CREER === $action) {
            $recherche = new Recherche();
            ChampsRecherche::appliquer($recherche, $champs);
            $this->em->persist($recherche);
            $this->em->flush();

            return 'Recherche créée : '.$recherche->titre().'.';
        }
        if (Action::RECHERCHE_MODIFIER !== $action) {
            throw new ErreurMcp(sprintf('Action de recherche inconnue : %s.', $action));
        }
        $recherche = $this->recherches->find((int) ($donnees['id'] ?? 0)) ?? throw new ErreurMcp('Cette recherche n\'existe plus.');
        ChampsRecherche::appliquer($recherche, $champs);
        $this->em->flush();

        return 'Recherche modifiée : '.$recherche->titre().'.';
    }
}
