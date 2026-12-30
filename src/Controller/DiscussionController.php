<?php

declare(strict_types=1);

namespace App\Controller;

use App\Discussion\Conversations;
use App\Discussion\DecisionProposition;
use App\Discussion\Discussion;
use App\Discussion\ListeConversations;
use App\Discussion\PanneauDiscussion;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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
    private const JETON_REFUSE = 'Jeton de sécurité invalide : rechargez la page puis réessayez.';
    /** Neuf chiffres au plus : le numéro tient dans un entier de la base. */
    private const NUMERO = '[0-9]{1,9}';

    public function __construct(
        private readonly Discussion $discussion,
        private readonly DecisionProposition $decision,
        private readonly PanneauDiscussion $panneau,
        private readonly Conversations $conversations,
        private readonly ListeConversations $liste,
    ) {
    }

    #[Route('/discussion', name: 'discussion', methods: ['GET'])]
    public function panneau(): Response
    {
        return $this->render('discussion/panneau.html.twig', $this->panneau->donnees());
    }

    #[Route('/discussion/conversations', name: 'discussion_historique', methods: ['GET'])]
    public function historique(): Response
    {
        return $this->render('discussion/historique.html.twig', [
            'conversations' => $this->liste->donnees(),
            'fournisseur' => $this->panneau->nomFournisseur(),
            'information' => null,
        ]);
    }

    #[Route('/discussion/conversations/{id}/ouvrir', name: 'discussion_ouvrir', requirements: ['id' => self::NUMERO], methods: ['POST'])]
    public function ouvrir(Request $request, int $id): Response
    {
        return $this->repondre($request, fn (): bool => $this->conversations->ouvrir($id), 'discussion');
    }

    #[Route('/discussion/conversations/{id}/supprimer', name: 'discussion_supprimer', requirements: ['id' => self::NUMERO], methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        return $this->repondre($request, fn (): bool => $this->conversations->supprimer($id), 'discussion_historique');
    }

    #[Route('/discussion/message', name: 'discussion_message', methods: ['POST'])]
    public function message(Request $request): Response
    {
        return $this->agir($request, fn () => $this->discussion->envoyer((string) $request->request->get('message')));
    }

    #[Route('/discussion/reessayer', name: 'discussion_reessayer', methods: ['POST'])]
    public function reessayer(Request $request): Response
    {
        return $this->agir($request, fn () => $this->discussion->reessayer());
    }

    #[Route('/discussion/cv', name: 'discussion_cv', methods: ['POST'])]
    public function cv(Request $request): Response
    {
        $fichier = $request->files->get('cv');

        return $this->agir($request, fn () => $this->discussion->deposerCv($fichier instanceof UploadedFile ? $fichier : null));
    }

    #[Route('/discussion/contexte', name: 'discussion_contexte', methods: ['POST'])]
    public function contexte(Request $request): Response
    {
        $champs = $request->request->all();
        // Poser un sujet choisit lui-même sa conversation : le champ « conversation » n'existe pas ici.
        $action = function () use ($champs, $request): void {
            if (!array_key_exists('sujet', $champs)) {
                $this->discussion->poserContexte((int) $request->request->get('variante'));

                return;
            }
            // Un tableau devient un sujet mal formé, jamais une erreur 500.
            $this->discussion->poserSujet(is_string($champs['sujet']) ? $champs['sujet'] : '');
        };

        return $this->repondre($request, function () use ($action): bool {
            $action();

            return true;
        }, 'discussion');
    }

    #[Route('/discussion/contexte/retirer', name: 'discussion_contexte_retirer', methods: ['POST'])]
    public function retirerContexte(Request $request): Response
    {
        return $this->agir($request, fn () => $this->discussion->retirerContexte());
    }

    #[Route('/discussion/nouvelle', name: 'discussion_nouvelle', methods: ['POST'])]
    public function nouvelle(Request $request): Response
    {
        return $this->agir($request, fn () => $this->discussion->nouvelle());
    }

    #[Route('/discussion/proposition/{id}/confirmer', name: 'discussion_confirmer', requirements: ['id' => self::NUMERO], methods: ['POST'])]
    public function confirmer(Request $request, int $id): Response
    {
        $cochees = array_values(array_filter($request->request->all('ecritures'), 'is_numeric'));

        return $this->agir($request, fn () => $this->decision->confirmer($id, array_map('intval', $cochees)));
    }

    #[Route('/discussion/proposition/{id}/annuler', name: 'discussion_annuler', requirements: ['id' => self::NUMERO], methods: ['POST'])]
    public function annuler(Request $request, int $id): Response
    {
        return $this->agir($request, fn () => $this->decision->annuler($id));
    }

    /**
     * Une action du panneau, sur la conversation nommée par le champ « conversation » s'il est là, sinon sur la courante.
     *
     * @param callable(): void $action
     */
    private function agir(Request $request, callable $action): Response
    {
        return $this->repondre($request, function () use ($request, $action): bool {
            if (!$this->viser($request)) {
                return false;
            }
            $action();

            return true;
        }, 'discussion');
    }

    /**
     * Le jeton est contrôlé avant toute lecture ou écriture (refusé, rien n'est écrit : sinon chaque requête d'un autre
     * site ajouterait une ligne au fil).
     *
     * @param callable(): bool $action faux si la conversation visée n'existe pas
     */
    private function repondre(Request $request, callable $action, string $retour): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            return $this->refuser(self::JETON_REFUSE);
        }
        // Un tour peut durer des minutes : on libère la session pour ne pas bloquer les autres pages.
        $request->hasSession() && $request->getSession()->save();
        set_time_limit(0);
        if (!$action()) {
            return $this->refuser(Discussion::CONVERSATION_INCONNUE);
        }

        return $this->redirectToRoute($retour, [], Response::HTTP_SEE_OTHER);
    }

    /** Faux : le champ « conversation » est mal formé (un tableau aussi) ou désigne une conversation disparue. */
    private function viser(Request $request): bool
    {
        $champs = $request->request->all();
        if (!array_key_exists('conversation', $champs)) {
            return true;
        }
        $id = $champs['conversation'];

        return is_string($id) && 1 === preg_match('/\A'.self::NUMERO.'\z/', $id) && $this->conversations->ouvrir((int) $id);
    }

    private function refuser(string $motif): Response
    {
        return $this->render('discussion/panneau.html.twig', $this->panneau->donnees($motif), new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
