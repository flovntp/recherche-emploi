<?php

declare(strict_types=1);

namespace App\Controller;

use App\Discussion\DecisionProposition;
use App\Discussion\Discussion;
use App\Discussion\HistoriqueDiscussion;
use App\Discussion\PanneauDiscussion;
use App\Discussion\RoleMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Panneau de discussion avec l'IA : un Turbo Frame « discussion » rechargé après chaque action (POST puis redirection).
 * Toutes les actions sont protégées par le même jeton CSRF ; seules les propositions affichées dans le fil peuvent être confirmées.
 */
final class DiscussionController extends AbstractController
{
    private const JETON = 'discussion';

    public function __construct(
        private readonly Discussion $discussion,
        private readonly DecisionProposition $decision,
        private readonly PanneauDiscussion $panneau,
        private readonly HistoriqueDiscussion $historique,
    ) {
    }

    #[Route('/discussion', name: 'discussion', methods: ['GET'])]
    public function panneau(): Response
    {
        return $this->render('discussion/panneau.html.twig', $this->panneau->donnees());
    }

    #[Route('/discussion/message', name: 'discussion_message', methods: ['POST'])]
    public function message(Request $request): RedirectResponse
    {
        return $this->agir($request, fn () => $this->discussion->envoyer((string) $request->request->get('message')));
    }

    #[Route('/discussion/reessayer', name: 'discussion_reessayer', methods: ['POST'])]
    public function reessayer(Request $request): RedirectResponse
    {
        return $this->agir($request, fn () => $this->discussion->reessayer());
    }

    #[Route('/discussion/cv', name: 'discussion_cv', methods: ['POST'])]
    public function cv(Request $request): RedirectResponse
    {
        $fichier = $request->files->get('cv');

        return $this->agir($request, fn () => $this->discussion->deposerCv($fichier instanceof UploadedFile ? $fichier : null));
    }

    #[Route('/discussion/contexte', name: 'discussion_contexte', methods: ['POST'])]
    public function contexte(Request $request): RedirectResponse
    {
        $variante = (int) $request->request->get('variante');

        return $this->agir($request, fn () => $this->discussion->poserContexte($variante));
    }

    #[Route('/discussion/contexte/retirer', name: 'discussion_contexte_retirer', methods: ['POST'])]
    public function retirerContexte(Request $request): RedirectResponse
    {
        return $this->agir($request, fn () => $this->discussion->retirerContexte());
    }

    #[Route('/discussion/nouvelle', name: 'discussion_nouvelle', methods: ['POST'])]
    public function nouvelle(Request $request): RedirectResponse
    {
        return $this->agir($request, fn () => $this->discussion->nouvelle());
    }

    #[Route('/discussion/proposition/{id}/confirmer', name: 'discussion_confirmer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function confirmer(Request $request, int $id): RedirectResponse
    {
        $cochees = array_values(array_filter($request->request->all('ecritures'), 'is_numeric'));

        return $this->agir($request, fn () => $this->decision->confirmer($id, array_map('intval', $cochees)));
    }

    #[Route('/discussion/proposition/{id}/annuler', name: 'discussion_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(Request $request, int $id): RedirectResponse
    {
        return $this->agir($request, fn () => $this->decision->annuler($id));
    }

    /** @param callable(): void $action */
    private function agir(Request $request, callable $action): RedirectResponse
    {
        if ($this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            // Un tour peut durer des minutes : on libère la session pour ne pas bloquer les autres pages.
            $request->hasSession() && $request->getSession()->save();
            set_time_limit(0);
            $action();
        } else {
            $this->historique->ajouter(RoleMessage::Information, 'Jeton de sécurité invalide : rechargez la page puis réessayez.');
        }

        return $this->redirectToRoute('discussion', [], Response::HTTP_SEE_OTHER);
    }
}
