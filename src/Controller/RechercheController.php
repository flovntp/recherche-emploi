<?php

declare(strict_types=1);

namespace App\Controller;

use App\Recherche\ExecutionRecherche;
use App\Recherche\PlanificationType;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use App\Recherche\RechercheType;
use App\Reglages\Reglages;
use App\Reglages\StockReglages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran /recherches : liste, création, modification, activation, suppression, « lancer maintenant » et planification. */
final class RechercheController extends AbstractController
{
    private const JETON = 'recherche';

    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly EntityManagerInterface $em,
        private readonly StockReglages $stock,
    ) {
    }

    #[Route('/recherches', name: 'recherches', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('recherche/index.html.twig', [
            'recherches' => $this->recherches->toutes(),
            'planification' => $this->formulairePlanification()->createView(),
        ]);
    }

    #[Route('/recherches/nouvelle', name: 'recherche_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request): Response
    {
        return $this->editer($request, new Recherche());
    }

    #[Route('/recherches/{id}/modifier', name: 'recherche_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Recherche $recherche): Response
    {
        return $this->editer($request, $recherche);
    }

    #[Route('/recherches/{id}/supprimer', name: 'recherche_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(Request $request, Recherche $recherche): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            $this->em->remove($recherche);
            $this->em->flush();
            $this->addFlash('succes', 'Recherche supprimée.');
        }

        return $this->redirectToRoute('recherches');
    }

    #[Route('/recherches/{id}/basculer', name: 'recherche_basculer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function basculer(Request $request, Recherche $recherche): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            $recherche->setActive(!$recherche->isActive());
            $this->em->flush();
        }

        return $this->redirectToRoute('recherches');
    }

    #[Route('/recherches/{id}/lancer', name: 'recherche_lancer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function lancer(Request $request, Recherche $recherche, ExecutionRecherche $execution, ClockInterface $horloge): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            set_time_limit(0);
            $resultat = $execution->executer($recherche, $horloge->now());
            $this->addFlash('succes', match ($resultat->nouvelles) {
                0 => 'Recherche exécutée : aucune nouvelle offre.',
                1 => 'Recherche exécutée : 1 nouvelle offre.',
                default => sprintf('Recherche exécutée : %d nouvelles offres.', $resultat->nouvelles),
            });
            foreach ($resultat->erreurs as $erreur) {
                $this->addFlash('erreur', $erreur);
            }
        }

        return $this->redirectToRoute('recherches');
    }

    #[Route('/recherches/planification', name: 'recherches_planification', methods: ['POST'])]
    public function planification(Request $request): Response
    {
        $formulaire = $this->formulairePlanification();
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->enregistrerPlanification($formulaire->getData());
            $this->addFlash('succes', 'Planification enregistrée.');

            return $this->redirectToRoute('recherches');
        }

        return $this->render('recherche/index.html.twig', [
            'recherches' => $this->recherches->toutes(),
            'planification' => $formulaire->createView(),
        ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function editer(Request $request, Recherche $recherche): Response
    {
        $formulaire = $this->createForm(RechercheType::class, $recherche);
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->em->persist($recherche);
            $this->em->flush();
            $this->addFlash('succes', 'Recherche enregistrée.');

            return $this->redirectToRoute('recherches');
        }

        return $this->render('recherche/edition.html.twig', [
            'recherche' => $recherche,
            'formulaire' => $formulaire,
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function formulairePlanification(): FormInterface
    {
        $reglages = $this->stock->charger();

        return $this->createForm(PlanificationType::class, [
            'executionsParJour' => $reglages->getExecutionsParJour(),
            'villeParDefaut' => $reglages->getVilleParDefaut(),
            'rayonParDefautKm' => $reglages->getRayonParDefautKm(),
        ], ['action' => $this->generateUrl('recherches_planification')]);
    }

    /** @param array{executionsParJour: int, villeParDefaut: ?string, rayonParDefautKm: ?int} $donnees */
    private function enregistrerPlanification(array $donnees): void
    {
        $reglages = $this->stock->charger();
        $reglages->setExecutionsParJour((int) ($donnees['executionsParJour'] ?? Reglages::EXECUTIONS_PAR_JOUR_DEFAUT));
        $reglages->setVilleParDefaut($donnees['villeParDefaut'] ?? null);
        $reglages->setRayonParDefautKm($donnees['rayonParDefautKm'] ?? null);
        $this->stock->enregistrer();
    }

    private function jetonValide(Request $request): bool
    {
        $valide = $this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'));
        if (!$valide) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        }

        return $valide;
    }
}
