<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\ContenuCv;
use App\Bibliotheque\ErreurBibliotheque;
use App\Bibliotheque\Metier;
use App\Bibliotheque\MetierRepository;
use App\Ia\ErreurFournisseur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran /bibliotheque : métiers, CV de base (créer, modifier, régénérer) et variantes par offre. */
final class BibliothequeController extends AbstractController
{
    public const JETON = 'bibliotheque';

    public function __construct(
        private readonly BibliothequeCv $bibliotheque,
        private readonly MetierRepository $metiers,
    ) {
    }

    #[Route('/bibliotheque', name: 'bibliotheque', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('bibliotheque/index.html.twig', ['metiers' => $this->metiers->tous()]);
    }

    #[Route('/bibliotheque/metier', name: 'bibliotheque_creer', methods: ['POST'])]
    public function creer(Request $request): RedirectResponse
    {
        $libelle = (string) $request->request->get('libelle');

        return $this->agir($request, fn () => $this->bibliotheque->creerMetier($libelle), 'Métier créé, CV de base généré.');
    }

    #[Route('/bibliotheque/metier/{id}/modifier', name: 'bibliotheque_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Metier $metier): Response
    {
        if (!$metier->aUnCvDeBase()) {
            return $this->redirectToRoute('bibliotheque');
        }
        if ($request->isMethod('POST')) {
            $saisie = $request->request->all('cv');

            return $this->agir($request, fn () => $this->bibliotheque->modifierBase($metier, ContenuCv::depuisTableau($saisie)), 'CV enregistré, PDF régénéré.');
        }

        return $this->render('bibliotheque/modifier.html.twig', ['metier' => $metier, 'contenu' => $metier->getContenu()]);
    }

    /** Page de confirmation (R13) : régénérer remplace le CV de base actuel. */
    #[Route('/bibliotheque/metier/{id}/regenerer', name: 'bibliotheque_regenerer_confirmer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirmerRegeneration(Metier $metier): Response
    {
        return $this->render('bibliotheque/regenerer.html.twig', ['metier' => $metier]);
    }

    #[Route('/bibliotheque/metier/{id}/regenerer', name: 'bibliotheque_regenerer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function regenerer(Request $request, Metier $metier): RedirectResponse
    {
        $confirme = $request->request->getBoolean('confirmer');

        return $this->agir($request, fn () => $this->bibliotheque->genererBase($metier, $confirme), 'CV de base généré.');
    }

    /** @param callable(): mixed $action */
    private function agir(Request $request, callable $action, string $succes): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirectToRoute('bibliotheque');
        }
        set_time_limit(0);
        try {
            $action();
            $this->addFlash('succes', $succes);
        } catch (ErreurBibliotheque|ErreurFournisseur $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('bibliotheque');
    }
}
