<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\ErreurBibliotheque;
use App\Bibliotheque\Metier;
use App\Bibliotheque\MetierRepository;
use App\Bibliotheque\VarianteRepository;
use App\Candidature\AjouteurAuSuivi;
use App\Ia\ErreurFournisseur;
use App\Offre\Offre;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran /offres/{id}/postuler : choix du métier, CV adapté et lettre générés par l'IA, relecture, téléchargement. */
final class PostulerController extends AbstractController
{
    public function __construct(
        private readonly BibliothequeCv $bibliotheque,
        private readonly MetierRepository $metiers,
        private readonly VarianteRepository $variantes,
        private readonly AjouteurAuSuivi $suivi,
    ) {
    }

    #[Route('/offres/{id}/postuler', name: 'postuler', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(Request $request, Offre $offre): Response
    {
        $metiers = $this->metiers->tous();
        $choisi = $this->metierChoisi($request, $offre, $metiers);

        return $this->render('postuler/index.html.twig', [
            'offre' => $offre,
            'metiers' => $metiers,
            'metier' => $choisi,
            'variante' => null === $choisi ? null : $this->variantes->trouver($choisi, $offre),
        ]);
    }

    #[Route('/offres/{id}/postuler', name: 'postuler_generer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function generer(Request $request, Offre $offre): Response
    {
        $metier = $this->metiers->find($request->request->getInt('metier'));
        if (!$this->jetonValide($request, $offre) || null === $metier) {
            $this->addFlash('erreur', 'Choisissez un métier, puis réessayez.');

            return $this->redirectToRoute('postuler', ['id' => $offre->getId()]);
        }
        set_time_limit(0);
        try {
            $this->bibliotheque->postuler($metier, $offre);
            $this->addFlash('succes', 'CV adapté et lettre générés.');
        } catch (ErreurBibliotheque|ErreurFournisseur $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->retour($offre, $metier);
    }

    #[Route('/offres/{id}/postuler/lettre', name: 'postuler_lettre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enregistrerLettre(Request $request, Offre $offre): RedirectResponse
    {
        $metier = $this->metiers->find($request->request->getInt('metier'));
        $variante = null === $metier ? null : $this->variantes->trouver($metier, $offre);
        if (!$this->jetonValide($request, $offre) || null === $metier || null === $variante) {
            $this->addFlash('erreur', 'Lettre introuvable ou jeton invalide : réessayez.');

            return $this->redirectToRoute('postuler', ['id' => $offre->getId()]);
        }
        try {
            $this->bibliotheque->enregistrerLettre($variante, (string) $request->request->get('lettre'));
            $this->addFlash('succes', 'Lettre enregistrée, PDF régénéré.');
        } catch (ErreurBibliotheque $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->retour($offre, $metier);
    }

    /** R14 : créée à « À envoyer » une fois la variante générée ; si l'offre est déjà suivie, on ouvre la candidature existante. */
    #[Route('/offres/{id}/postuler/suivi', name: 'postuler_suivi', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ajouterAuSuivi(Request $request, Offre $offre): RedirectResponse
    {
        $metier = $this->metiers->find($request->request->getInt('metier'));
        $variante = null === $metier ? null : $this->variantes->trouver($metier, $offre);
        if (!$this->jetonValide($request, $offre) || null === $metier || null === $variante) {
            $this->addFlash('erreur', 'Générez d\'abord le CV adapté et la lettre, puis ajoutez au suivi.');

            return $this->redirectToRoute('postuler', ['id' => $offre->getId()]);
        }
        [$candidature, $creee] = $this->suivi->ajouter($offre, $variante);
        $this->addFlash($creee ? 'succes' : 'info', match (true) {
            $creee => 'Candidature ajoutée au suivi (À envoyer).',
            $variante === $candidature->getVariante() => 'Cette offre est déjà dans votre suivi, avec ce CV et cette lettre.',
            default => 'Cette offre est déjà dans votre suivi.',
        });

        return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
    }

    /** @param list<Metier> $metiers */
    private function metierChoisi(Request $request, Offre $offre, array $metiers): ?Metier
    {
        $demande = $request->query->getInt('metier');
        foreach ($metiers as $metier) {
            if ($metier->getId() === $demande) {
                return $metier;
            }
        }

        return $this->bibliotheque->metierCorrespondant($offre, $metiers);
    }

    private function jetonValide(Request $request, Offre $offre): bool
    {
        return $this->isCsrfTokenValid('postuler-'.$offre->getId(), (string) $request->request->get('_token'));
    }

    private function retour(Offre $offre, Metier $metier): RedirectResponse
    {
        return $this->redirectToRoute('postuler', ['id' => $offre->getId(), 'metier' => $metier->getId()]);
    }
}
