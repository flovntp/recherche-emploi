<?php

declare(strict_types=1);

namespace App\Controller;

use App\Discussion\VueProposition;
use App\Mcp\Application\DecisionExterne;
use App\Mcp\Application\ResultatApplication;
use App\Mcp\ContexteMcp;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\PropositionRepository;
use App\Mcp\Serveur\JetonMcp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Écran « À confirmer » : les propositions déposées par un Claude branché de l'extérieur (/mcp).
 * Rien n'est écrit sans le clic ; le résultat est dit par un message flash.
 */
final class PropositionController extends AbstractController
{
    private const JETON = 'propositions';

    public function __construct(private readonly DecisionExterne $decision)
    {
    }

    #[Route('/propositions', name: 'propositions', methods: ['GET'])]
    public function liste(PropositionRepository $propositions, JetonMcp $jeton): Response
    {
        return $this->render('proposition/index.html.twig', [
            'lignes' => array_map(
                static fn (PropositionEcriture $p): array => ['vue' => VueProposition::depuis($p), 'creeLe' => $p->getCreeLe()],
                $propositions->enAttenteDe(ContexteMcp::ORIGINE_HTTP),
            ),
            'branche' => null !== $jeton->actif(),
            'jeton' => self::JETON,
        ]);
    }

    #[Route('/propositions/{id}/confirmer', name: 'proposition_confirmer', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function confirmer(Request $request, int $id): RedirectResponse
    {
        $cochees = array_map('intval', array_values(array_filter($request->request->all('ecritures'), 'is_numeric')));

        return $this->agir($request, fn () => $this->annoncer($this->decision->confirmer($id, $cochees)));
    }

    #[Route('/propositions/{id}/annuler', name: 'proposition_annuler', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function annuler(Request $request, int $id): RedirectResponse
    {
        return $this->agir($request, function () use ($id): void {
            $this->decision->annuler($id);
            $this->addFlash('info', 'Proposition annulée : rien n\'a été modifié.');
        });
    }

    /** @param callable(): void $action */
    private function agir(Request $request, callable $action): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide : rien n\'a été modifié, réessayez.');
        } else {
            try {
                $action();
            } catch (ErreurMcp $e) {
                $this->addFlash('erreur', $e->getMessage());
            }
        }

        return $this->redirectToRoute('propositions', [], Response::HTTP_SEE_OTHER);
    }

    /** Ce qui a été noté d'un côté (le message de l'écriture dit déjà quoi), chaque élément en échec de l'autre. */
    private function annoncer(ResultatApplication $resultat): void
    {
        $notes = [];
        foreach ($resultat->lignes as $ligne) {
            if (EtatElement::Appliquee === $ligne['etat']) {
                $notes[] = rtrim($ligne['message'] ?? $ligne['titre'], '.');
            } elseif (EtatElement::Echec === $ligne['etat']) {
                $this->addFlash('erreur', sprintf('Non noté, %s : %s', $ligne['titre'], $ligne['message']));
            }
        }
        if ([] !== $notes) {
            $this->addFlash('succes', 'Noté : '.implode(' ; ', $notes).'.');
        }
    }
}
