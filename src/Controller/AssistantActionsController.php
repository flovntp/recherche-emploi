<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\ErreurAssistant;
use App\Configuration\ErreurSecret;
use App\Assistant\EtapeAssistant;
use App\Assistant\Etape\EtapeFournisseur;
use App\Assistant\Etape\EtapeProfil;
use App\Assistant\Etape\EtapeRecherche;
use App\Assistant\Etape\EtapeSources;
use App\Ia\ErreurFournisseur;
use App\Ia\ResultatTest;
use App\Profil\ErreurLinkedin;
use App\Profil\ErreurProfil;
use App\Profil\QuestionProfil;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Actions (POST) de l'assistant : chacune délègue à la classe de son étape, puis revient à l'écran de l'étape
 * avec un message (R24). Jeton de sécurité commun : « assistant ».
 */
final class AssistantActionsController extends AbstractController
{
    /** Drapeau de requête qui fait afficher l'avertissement LinkedIn (R31) à l'écran de l'étape 2. */
    public const PARAMETRE_LINKEDIN = 'linkedin';

    public function __construct(
        private readonly EtapeFournisseur $fournisseur,
        private readonly EtapeProfil $profil,
        private readonly EtapeSources $sources,
        private readonly EtapeRecherche $recherche,
    ) {
    }

    #[Route('/assistant/fournisseur/{identifiant}/tester', name: 'assistant_fournisseur_tester', requirements: ['identifiant' => '[a-z0-9_-]+'], methods: ['POST'])]
    public function testerFournisseur(string $identifiant, Request $request): RedirectResponse
    {
        return $this->executer($request, EtapeAssistant::Fournisseur, fn (): string => $this->messageTest(
            $this->fournisseur->tester($identifiant, (string) $request->request->get('secret')),
        ));
    }

    #[Route('/assistant/profil/cv', name: 'assistant_profil_cv', methods: ['POST'])]
    public function deposerCv(Request $request): RedirectResponse
    {
        $fichier = $request->files->get('cv');

        return $this->executer($request, EtapeAssistant::Profil, fn (): string => $this->messageImport(
            $fichier instanceof UploadedFile ? $this->profil->importerPdf($fichier) : throw new ErreurProfil('Choisissez un fichier PDF.'),
        ));
    }

    #[Route('/assistant/profil/lien', name: 'assistant_profil_lien', methods: ['POST'])]
    public function importerLien(Request $request): RedirectResponse
    {
        return $this->executer(
            $request,
            EtapeAssistant::Profil,
            fn (): string => $this->messageImport($this->profil->importerUrl((string) $request->request->get('url'))),
            [self::PARAMETRE_LINKEDIN => ErreurLinkedin::class],
        );
    }

    #[Route('/assistant/profil/question/{id}/repondre', name: 'assistant_profil_repondre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function repondre(QuestionProfil $question, Request $request): RedirectResponse
    {
        return $this->executer($request, EtapeAssistant::Profil, function () use ($question, $request): string {
            $modifies = $this->profil->repondre($question, (string) $request->request->get('reponse'));

            return $modifies > 0 ? 'Réponse enregistrée, profil enrichi.' : 'Réponse enregistrée, rien à ajouter au profil.';
        });
    }

    #[Route('/assistant/profil/question/{id}/passer', name: 'assistant_profil_passer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function passerQuestion(QuestionProfil $question, Request $request): RedirectResponse
    {
        return $this->executer($request, EtapeAssistant::Profil, function () use ($question): string {
            $this->profil->passer($question);

            return 'Question passée.';
        });
    }

    #[Route('/assistant/profil/valider', name: 'assistant_profil_valider', methods: ['POST'])]
    public function validerProfil(Request $request): RedirectResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->versEtape(EtapeAssistant::Profil);
        }
        try {
            $this->profil->valider();
        } catch (ErreurAssistant $e) {
            $this->addFlash('erreur', $e->getMessage());

            return $this->versEtape(EtapeAssistant::Profil);
        }

        return $this->versEtape(EtapeAssistant::Sources);
    }

    #[Route('/assistant/sources/{identifiant}', name: 'assistant_source', requirements: ['identifiant' => '[a-z0-9_-]+'], methods: ['POST'])]
    public function enregistrerSource(string $identifiant, Request $request): RedirectResponse
    {
        $saisies = array_map('strval', $request->request->all('champs'));

        return $this->executer($request, EtapeAssistant::Sources, fn (): string => $this->messageTest(
            $this->sources->enregistrerEtTester($identifiant, $saisies),
        ));
    }

    #[Route('/assistant/recherche', name: 'assistant_recherche', methods: ['POST'])]
    public function lancerRecherche(Request $request): RedirectResponse
    {
        $rayon = $request->request->get('rayon');

        return $this->executer($request, EtapeAssistant::Recherche, function () use ($request, $rayon): string {
            $resultat = $this->recherche->lancer(
                (string) $request->request->get('intitules'),
                'ville' !== $request->request->get('mode'),
                (string) $request->request->get('ville'),
                is_numeric($rayon) ? (int) $rayon : null,
            );

            return sprintf('Recherche enregistrée et lancée : %d offre(s) trouvée(s).', $resultat->nouvelles);
        });
    }

    /**
     * @param callable(): string                $action message de succès
     * @param array<string, class-string>       $drapeaux paramètre de requête ajouté au retour si cette erreur est levée
     */
    private function executer(Request $request, EtapeAssistant $retour, callable $action, array $drapeaux = []): RedirectResponse
    {
        if (!$this->jetonValide($request)) {
            return $this->versEtape($retour);
        }
        try {
            $this->addFlash('succes', $action());
        } catch (ErreurAssistant|ErreurProfil|ErreurFournisseur|ErreurSecret $e) {
            $this->addFlash('erreur', $e->getMessage());

            return $this->versEtape($retour, $this->parametres($e, $drapeaux));
        }

        return $this->versEtape($retour);
    }

    /**
     * @param array<string, class-string> $drapeaux
     *
     * @return array<string, int>
     */
    private function parametres(\Throwable $erreur, array $drapeaux): array
    {
        $retenus = [];
        foreach ($drapeaux as $nom => $classe) {
            if ($erreur instanceof $classe) {
                $retenus[$nom] = 1;
            }
        }

        return $retenus;
    }

    /** @param array<string, int> $parametres */
    private function versEtape(EtapeAssistant $etape, array $parametres = []): RedirectResponse
    {
        return $this->redirectToRoute('assistant_etape', ['numero' => $etape->value] + $parametres);
    }

    private function messageTest(ResultatTest $resultat): string
    {
        if (!$resultat->reussi) {
            throw new ErreurAssistant($resultat->message.' Corrigez, puis réessayez.');
        }

        return $resultat->message;
    }

    private function messageImport(int $questions): string
    {
        return 0 === $questions ? 'Profil extrait. Aucune question à vérifier.' : sprintf('Profil extrait. %d question(s) à vérifier.', $questions);
    }

    private function jetonValide(Request $request): bool
    {
        $valide = $this->isCsrfTokenValid(AssistantController::JETON, (string) $request->request->get('_token'));
        if (!$valide) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        }

        return $valide;
    }
}
