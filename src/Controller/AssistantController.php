<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\Etape\RegistreEtapes;
use App\Assistant\RedirectionVersAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Assistant de première connexion : pages (reprise, étape, « C'est prêt »), « Passer pour l'instant » et « Plus tard ». */
final class AssistantController extends AbstractController
{
    public const JETON = 'assistant';
    private const NUMEROS = '[1-6]';

    public function __construct(
        private readonly SuiviAssistant $suivi,
        private readonly RegistreEtapes $etapes,
    ) {
    }

    /** Reprend là où on s'est arrêté : l'étape courante, ou « C'est prêt » quand les étapes 1 à 4 sont faites ou passées. */
    #[Route('/assistant', name: 'assistant', methods: ['GET'])]
    public function reprendre(): RedirectResponse
    {
        $courante = $this->suivi->courante();

        return null === $courante ? $this->redirectToRoute('assistant_pret') : $this->redirectToRoute('assistant_etape', ['numero' => $courante->value]);
    }

    #[Route('/assistant/etape/{numero}', name: 'assistant_etape', requirements: ['numero' => self::NUMEROS], methods: ['GET'])]
    public function etape(int $numero): Response
    {
        $etape = EtapeAssistant::from($numero);

        return $this->render('assistant/etape.html.twig', [
            'etape' => $etape,
            'statut' => $this->suivi->statut($etape),
            'lignes' => $this->suivi->lignes(),
            'suivant' => $this->suivante($etape),
        ] + $this->etapes->donnees($etape));
    }

    #[Route('/assistant/pret', name: 'assistant_pret', methods: ['GET'])]
    public function pret(): Response
    {
        if (!$this->suivi->complete()) {
            return $this->redirectToRoute('assistant');
        }

        return $this->render('assistant/pret.html.twig', [
            'lignes' => $this->suivi->lignes(),
            'aReprendre' => $this->suivi->aReprendre(),
        ]);
    }

    /** « Passer pour l'instant » : sans perte, l'étape se reprend plus tard (assistant ou Réglages). */
    #[Route('/assistant/etape/{numero}/passer', name: 'assistant_passer', requirements: ['numero' => self::NUMEROS], methods: ['POST'])]
    public function passer(int $numero, Request $request): RedirectResponse
    {
        $etape = EtapeAssistant::from($numero);
        if ($this->jetonValide($request)) {
            try {
                $this->suivi->marquer($etape, StatutEtape::Passee);
            } catch (ErreurAssistant $e) {
                $this->addFlash('erreur', $e->getMessage());

                return $this->redirectToRoute('assistant_etape', ['numero' => $numero]);
            }
        }
        $suivante = $this->suivante($etape);

        return null === $suivante ? $this->redirectToRoute('assistant_pret') : $this->redirectToRoute('assistant_etape', ['numero' => $suivante->value]);
    }

    /** « Plus tard » : l'assistant ne s'impose plus pendant cette session ; il reste accessible depuis Réglages. */
    #[Route('/assistant/plus-tard', name: 'assistant_plus_tard', methods: ['POST'])]
    public function plusTard(Request $request): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            $request->getSession()->set(RedirectionVersAssistant::CLE_SESSION_PLUS_TARD, true);
        }

        return $this->redirectToRoute('offres');
    }

    /** L'étape qui suit, sans passer par les étapes « bientôt » depuis la dernière étape disponible ; null : écran final. */
    private function suivante(EtapeAssistant $etape): ?EtapeAssistant
    {
        $suivante = $etape->suivante();

        return null !== $suivante && $suivante->disponible() ? $suivante : null;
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
