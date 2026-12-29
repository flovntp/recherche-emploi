<?php

declare(strict_types=1);

namespace App\Controller;

use App\Profil\Form\ProfilType;
use App\Profil\StockProfil;
use App\Securite\JetonFormulaire;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page Profil : dépôt du CV, question en cours, édition à la main. */
final class ProfilController extends AbstractController
{
    use RetourJetonRefuse;

    #[Route('/profil', name: 'profil', methods: ['GET', 'POST'])]
    public function index(Request $request, StockProfil $stock): Response
    {
        $profil = $stock->charger();
        $formulaire = $this->createForm(ProfilType::class, $profil);
        $formulaire->handleRequest($request);
        if (JetonFormulaire::refuse($formulaire)) {
            return $this->retourJetonRefuse($this->generateUrl('profil'));
        }

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $stock->enregistrer();
            $this->addFlash('succes', 'Profil enregistré.');

            return $this->redirectToRoute('profil');
        }

        return $this->render('profil/index.html.twig', [
            'profil' => $profil,
            'formulaire' => $formulaire,
            'question' => $profil->questionEnAttente(),
            'restantes' => $profil->nombreQuestionsEnAttente(),
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
