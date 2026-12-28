<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\EtapeAssistant;
use App\Configuration\ErreurSecret;
use App\Mcp\Branchement\JetonAMontrer;
use App\Mcp\Serveur\JetonMcp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Actions de l'étape 6 du guidage : créer, remplacer ou effacer le jeton de /mcp. « Créer » ne remplace jamais
 * un jeton existant (double clic, onglet resté ouvert) ; seul « Remplacer », confirmé dans la page, le fait.
 */
final class BranchementMcpController extends AbstractController
{
    private const JETON = 'branchement_mcp';
    private const CLE_ABSENTE = 'Le jeton ne peut pas être créé : la clé qui protège les secrets enregistrés n\'est pas configurée sur le serveur, ou n\'est pas valide. Elle se prépare une fois, à l\'installation (README, « Chiffrement des secrets »).';

    public function __construct(
        private readonly JetonMcp $jetons,
        private readonly JetonAMontrer $aMontrer,
    ) {
    }

    #[Route('/branchement-mcp/jeton', name: 'mcp_jeton_creer', methods: ['POST'])]
    public function creer(Request $request): RedirectResponse
    {
        return $this->agir($request, function () use ($request): void {
            if (null !== $this->jetons->actif()) {
                $this->addFlash('info', 'Un jeton existe déjà. Pour en obtenir un nouveau, utilisez « Remplacer le jeton ».');

                return;
            }
            $this->generer($request);
        });
    }

    #[Route('/branchement-mcp/jeton/remplacer', name: 'mcp_jeton_remplacer', methods: ['POST'])]
    public function remplacer(Request $request): RedirectResponse
    {
        return $this->agir($request, fn () => $this->generer($request));
    }

    #[Route('/branchement-mcp/debrancher', name: 'mcp_debrancher', methods: ['POST'])]
    public function debrancher(Request $request): RedirectResponse
    {
        return $this->agir($request, function (): void {
            $this->jetons->effacer();
            $this->addFlash('succes', 'Claude est débranché : le jeton est effacé, les clients déjà configurés sont refusés.');
        });
    }

    private function generer(Request $request): void
    {
        try {
            $this->jetons->generer();
        } catch (ErreurSecret) {
            $this->addFlash('erreur', self::CLE_ABSENTE);

            return;
        }
        $this->aMontrer->annoncer($request);
    }

    /** @param callable(): void $action */
    private function agir(Request $request, callable $action): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        } elseif ($this->jetons->impose()) {
            $this->addFlash('info', 'Le jeton est fixé par la configuration du serveur : il ne se change pas depuis l\'appli.');
        } else {
            $action();
        }

        return $this->redirectToRoute('assistant_etape', ['numero' => EtapeAssistant::Mcp->value], Response::HTTP_SEE_OTHER);
    }
}
