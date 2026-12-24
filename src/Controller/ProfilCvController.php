<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ia\ErreurFournisseur;
use App\Profil\ErreurProfil;
use App\Profil\TraitementCv;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Dépôt d'un CV (PDF) ou import depuis une URL : extraction du profil puis questions ciblées. */
final class ProfilCvController extends AbstractController
{
    private const JETON = 'profil-cv';

    public function __construct(private readonly TraitementCv $traitement)
    {
    }

    #[Route('/profil/cv', name: 'profil_cv', methods: ['POST'])]
    public function deposer(Request $request): RedirectResponse
    {
        $fichier = $request->files->get('cv');

        return $this->traiter($request, static fn (TraitementCv $t): int => $fichier instanceof UploadedFile
            ? $t->importerPdf($fichier)
            : throw new ErreurProfil('Choisissez un fichier PDF.'));
    }

    #[Route('/profil/cv-url', name: 'profil_cv_url', methods: ['POST'])]
    public function importerUrl(Request $request): RedirectResponse
    {
        $url = (string) $request->request->get('url');

        return $this->traiter($request, static fn (TraitementCv $t): int => $t->importerUrl($url));
    }

    /** @param callable(TraitementCv): int $action */
    private function traiter(Request $request, callable $action): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirectToRoute('profil');
        }
        set_time_limit(0);
        try {
            $questions = $action($this->traitement);
            $this->addFlash('succes', sprintf('Profil extrait du CV. %d question(s) à vérifier.', $questions));
        } catch (ErreurProfil|ErreurFournisseur $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('profil');
    }
}
