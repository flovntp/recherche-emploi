<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ia\ErreurFournisseur;
use App\Profil\AssistantQuestions;
use App\Profil\ErreurProfil;
use App\Profil\QuestionProfil;
use App\Profil\StockProfil;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Réponse (ou passage) d'une question de profil, une à la fois. */
final class QuestionProfilController extends AbstractController
{
    private const JETON = 'profil-question';

    public function __construct(
        private readonly AssistantQuestions $assistant,
        private readonly StockProfil $stock,
    ) {
    }

    #[Route('/profil/questions/{id}/repondre', name: 'profil_question_repondre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function repondre(QuestionProfil $question, Request $request): RedirectResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->redirectToRoute('profil');
        }
        set_time_limit(0);
        try {
            $modifies = $this->assistant->repondre($this->stock->charger(), $question, (string) $request->request->get('reponse'));
            $this->addFlash('succes', $modifies > 0 ? 'Réponse enregistrée, profil enrichi.' : 'Réponse enregistrée, rien à ajouter au profil.');
        } catch (ErreurProfil|ErreurFournisseur $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('profil');
    }

    #[Route('/profil/questions/{id}/passer', name: 'profil_question_passer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function passer(QuestionProfil $question, Request $request): RedirectResponse
    {
        if ($this->jetonValide($request)) {
            try {
                $this->assistant->passer($question);
            } catch (ErreurProfil $e) {
                $this->addFlash('erreur', $e->getMessage());
            }
        }

        return $this->redirectToRoute('profil');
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
