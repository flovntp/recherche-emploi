<?php

declare(strict_types=1);

namespace App\Controller;

use App\Offre\FiltreOffres;
use App\Offre\FiltreOffresType;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use App\Offre\RegistreSources;
use App\Offre\SuiviVisites;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Écran /offres : liste filtrée (formulaire GET), écarter / rétablir.
 * Le bouton « Postuler » pointe vers /offres/{id}/postuler, route du lot « Postuler ».
 */
final class OffreController extends AbstractController
{
    public function __construct(
        private readonly OffreRepository $offres,
        private readonly RegistreSources $sources,
        private readonly SuiviVisites $visites,
        private readonly ClockInterface $horloge,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/offres', name: 'offres', methods: ['GET'])]
    public function index(Request $request, RechercheRepository $recherches): Response
    {
        $reference = $this->visites->ouvrirListe($this->horloge->now());
        $filtre = new FiltreOffres();
        $formulaire = $this->createForm(FiltreOffresType::class, $filtre, [
            'sources' => $this->sources->noms(),
            'contrats' => $this->offres->contrats(),
        ]);
        $formulaire->handleRequest($request);
        $liste = !$formulaire->isSubmitted() || $formulaire->isValid() ?$this->offres->rechercher($filtre, $reference) : [];

        return $this->render('offre/index.html.twig', [
            'formulaire' => $formulaire,
            'offres' => $liste,
            'reference' => $reference,
            'nouvelles' => $this->offres->compterNouvelles($reference),
            'sources' => $this->sources->noms(),
            'sourceEnZoneConfiguree' => $this->sources->aUneSourceEnZone(),
            'aucuneRecherche' => [] === $recherches->toutes(),
            'ecartees' => $filtre->ecartees,
        ]);
    }

    #[Route('/offres/{id}/ecarter', name: 'offre_ecarter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ecarter(Request $request, Offre $offre): RedirectResponse
    {
        return $this->changer($request, $offre, true, 'Offre écartée.');
    }

    #[Route('/offres/{id}/retablir', name: 'offre_retablir', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retablir(Request $request, Offre $offre): RedirectResponse
    {
        return $this->changer($request, $offre, false, 'Offre rétablie.');
    }

    private function changer(Request $request, Offre $offre, bool $ecartee, string $message): RedirectResponse
    {
        if ($this->isCsrfTokenValid('offre-'.$offre->getId(), (string) $request->request->get('_token'))) {
            $offre->setEcartee($ecartee);
            $this->em->flush();
            $this->addFlash('succes', $message);
        } else {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        }

        return $this->redirectToRoute('offres', $ecartee ? [] : ['ecartees' => 1, 'masquerExpirees' => 1]);
    }
}
