<?php

declare(strict_types=1);

namespace App\Controller;

use App\Offre\Offre;
use App\Recherche\ExecutionRecherche;
use App\Recherche\MenageResultats;
use App\Recherche\PlanificationType;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use App\Recherche\RechercheType;
use App\Recherche\ResultatExecution;
use App\Reglages\Reglages;
use App\Reglages\StockReglages;
use App\Securite\JetonFormulaire;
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
    use RetourJetonRefuse;

    private const JETON = 'recherche';
    /** Seuil proposé à la création ; 0 = aucun seuil (le curseur ne peut pas rester vide). */
    private const SEUIL_PAR_DEFAUT = 60;

    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly EntityManagerInterface $em,
        private readonly StockReglages $stock,
        private readonly ExecutionRecherche $execution,
        private readonly ClockInterface $horloge,
        private readonly MenageResultats $menage,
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
        $recherche = new Recherche();
        $recherche->setSeuilConcordance(self::SEUIL_PAR_DEFAUT);

        return $this->editer($request, $recherche);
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

    /** Interrupteur « Notifications » d'une recherche (R50). */
    #[Route('/recherches/{id}/notifier', name: 'recherche_notifier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function notifier(Request $request, Recherche $recherche): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            $recherche->setNotifier(!$recherche->isNotifier());
            $this->em->flush();
        }

        return $this->redirectToRoute('recherches');
    }

    #[Route('/recherches/{id}/lancer', name: 'recherche_lancer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function lancer(Request $request, Recherche $recherche): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            $this->executer($recherche, 'Recherche exécutée');
        }

        return $this->redirectToRoute('recherches');
    }

    #[Route('/recherches/planification', name: 'recherches_planification', methods: ['POST'])]
    public function planification(Request $request): Response
    {
        $formulaire = $this->formulairePlanification();
        $formulaire->handleRequest($request);
        if (JetonFormulaire::refuse($formulaire)) {
            // Cette route n'accepte que POST : retour à la liste, qui porte le formulaire.
            return $this->retourJetonRefuse($this->generateUrl('recherches'));
        }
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
        $avant = clone $recherche; // le formulaire écrit dans $recherche
        $formulaire = $this->createForm(RechercheType::class, $recherche);
        if (!$formulaire->isSubmitted() && null === $recherche->getSeuilConcordance()) {
            $formulaire->get('seuilConcordance')->setData(0);
        }
        $formulaire->handleRequest($request);
        if (JetonFormulaire::refuse($formulaire)) {
            // $recherche porte déjà la saisie reçue : surtout aucun flush avant la redirection.
            return $this->retourJetonRefuse($request->getRequestUri());
        }
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->em->persist($recherche);
            $this->em->flush();
            // Lancée tout de suite (sources rapides seulement, quota Adzuna respecté), comme au parcours de départ.
            if ($recherche->isActive()) {
                $resultat = $this->executer($recherche, 'Recherche enregistrée et lancée');
                $this->retirerLesAnciennes($avant, $recherche, $resultat->offresTrouvees);

                return $this->redirectToRoute('offres', ['recherche' => $recherche->getId()]);
            }
            $this->retirerLesAnciennes($avant, $recherche, []);
            $this->addFlash('succes', 'Recherche enregistrée (en pause, elle n\'est pas lancée).');

            return $this->redirectToRoute('recherches');
        }

        return $this->render('recherche/edition.html.twig', [
            'recherche' => $recherche,
            'formulaire' => $formulaire,
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Exécute la recherche et dit ce qu'elle a trouvé ; les erreurs de source s'affichent à part. */
    private function executer(Recherche $recherche, string $prefixe): ResultatExecution
    {
        set_time_limit(0);
        $resultat = $this->execution->executer($recherche, $this->horloge->now());
        $this->addFlash('succes', sprintf('%s : %s.', $prefixe, match ($resultat->nouvelles) {
            0 => 'aucune nouvelle offre',
            1 => '1 nouvelle offre',
            default => sprintf('%d nouvelles offres', $resultat->nouvelles),
        }));
        foreach ($resultat->erreurs as $erreur) {
            $this->addFlash('erreur', $erreur);
        }

        return $resultat;
    }

    /** @param list<Offre> $trouvees */
    private function retirerLesAnciennes(Recherche $avant, Recherche $recherche, array $trouvees): void
    {
        $retirees = $this->menage->apresModification($avant, $recherche, $trouvees);
        if ($retirees > 0) {
            $this->addFlash('succes', 1 === $retirees
                ? '1 offre trouvée avec les anciens critères a été retirée de cette recherche.'
                : sprintf('%d offres trouvées avec les anciens critères ont été retirées de cette recherche.', $retirees));
        }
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
