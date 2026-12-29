<?php

declare(strict_types=1);

namespace App\Controller;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Candidature\CandidatureType;
use App\Candidature\DonneesCandidature;
use App\Candidature\ExportCsvSuivi;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\OffreDuSuivi;
use App\Candidature\RedacteurRelance;
use App\Candidature\SelectionSuivi;
use App\Candidature\StatutCandidature;
use App\Ia\ErreurFournisseur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écrans /suivi : tableau filtrable, ajout manuel, détail modifiable avec historique et brouillon de relance, export CSV, suppression. */
final class SuiviController extends AbstractController
{
    private const JETON = 'suivi';
    private const CLE_BROUILLON = 'suivi_brouillon_';

    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly MiseAJourCandidature $miseAJour,
        private readonly RedacteurRelance $redacteur,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/suivi', name: 'suivi', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $liste = $this->selection($request);

        return $this->render('suivi/index.html.twig', [
            'candidatures' => $liste,
            'total' => $this->candidatures->count([]),
            'statuts' => StatutCandidature::cases(),
            'statut' => $this->statutDemande($request),
            'filtre' => SelectionSuivi::filtreValide($request->query->getString('filtre')),
            'maintenant' => $this->horloge->now(),
        ]);
    }

    #[Route('/suivi/export.csv', name: 'suivi_export', methods: ['GET'])]
    public function exporter(Request $request): Response
    {
        $reponse = new Response(ExportCsvSuivi::contenu($this->selection($request)));
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', 'attachment; filename="'.ExportCsvSuivi::NOM_FICHIER.'"');

        return $reponse;
    }

    #[Route('/suivi/ajouter', name: 'suivi_ajouter', methods: ['GET', 'POST'])]
    public function ajouter(Request $request): Response
    {
        $formulaire = $this->createForm(CandidatureType::class, new DonneesCandidature());
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $candidature = $this->miseAJour->creer($formulaire->getData());
            $this->addFlash('succes', sprintf('Candidature ajoutée : %s.', $candidature->getEntreprise()));

            return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
        }

        return $this->render('suivi/ajouter.html.twig', ['formulaire' => $formulaire], $this->statutReponse($formulaire));
    }

    #[Route('/suivi/{id}', name: 'suivi_detail', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function detail(Request $request, Candidature $candidature, OffreDuSuivi $offreLiee): Response
    {
        $options = ['offre_liee' => null !== $candidature->getOffre()];
        $formulaire = $this->createForm(CandidatureType::class, DonneesCandidature::depuis($candidature), $options);
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->miseAJour->modifier($candidature, $formulaire->getData());
            $this->addFlash('succes', 'Candidature enregistrée.');

            return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
        }
        $session = $request->getSession();

        return $this->render('suivi/detail.html.twig', [
            'candidature' => $candidature,
            'formulaire' => $formulaire,
            'brouillon' => $session->remove(self::CLE_BROUILLON.$candidature->getId()),
            'maintenant' => $this->horloge->now(),
        ] + $offreLiee->variables($candidature), $this->statutReponse($formulaire));
    }

    #[Route('/suivi/{id}/echange', name: 'suivi_echange', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function echange(Request $request, Candidature $candidature): RedirectResponse
    {
        if (!$this->jetonValide($request, $candidature)) {
            return $this->jetonRefuse($candidature);
        }
        try {
            $this->miseAJour->ajouterEchange($candidature, (string) $request->request->get('texte'));
            $this->addFlash('succes', 'Échange ajouté à l\'historique.');
        } catch (\InvalidArgumentException) {
            $this->addFlash('erreur', 'Écrivez le texte de l\'échange avant de l\'ajouter.');
        }

        return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
    }

    /** Le brouillon est gardé en session le temps d'un affichage : jamais enregistré, jamais envoyé. */
    #[Route('/suivi/{id}/brouillon', name: 'suivi_brouillon', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function brouillon(Request $request, Candidature $candidature): RedirectResponse
    {
        if (!$this->jetonValide($request, $candidature)) {
            return $this->jetonRefuse($candidature);
        }
        set_time_limit(0);
        try {
            $texte = $this->redacteur->brouillon($candidature, $this->horloge->now());
            $request->getSession()->set(self::CLE_BROUILLON.$candidature->getId(), $texte);
            $this->addFlash('succes', 'Brouillon de relance rédigé : relisez-le avant de le copier.');
        } catch (ErreurFournisseur $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
    }

    /** Suppression en deux temps : la page de confirmation (GET), puis la suppression (POST). */
    #[Route('/suivi/{id}/supprimer', name: 'suivi_supprimer', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function supprimer(Request $request, Candidature $candidature): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('suivi/supprimer.html.twig', ['candidature' => $candidature]);
        }
        if (!$this->jetonValide($request, $candidature)) {
            return $this->jetonRefuse($candidature);
        }
        $this->miseAJour->supprimer($candidature);
        $this->addFlash('succes', 'Candidature supprimée.');

        return $this->redirectToRoute('suivi');
    }

    /** @return list<Candidature> */
    private function selection(Request $request): array
    {
        return SelectionSuivi::appliquer(
            $this->candidatures->toutes(),
            $this->statutDemande($request),
            SelectionSuivi::filtreValide($request->query->getString('filtre')),
            $this->horloge->now(),
        );
    }

    private function statutDemande(Request $request): ?StatutCandidature
    {
        return StatutCandidature::tryFrom($request->query->getString('statut'));
    }

    private function jetonValide(Request $request, Candidature $candidature): bool
    {
        return $this->isCsrfTokenValid(self::JETON.$candidature->getId(), (string) $request->request->get('_token'));
    }

    private function jetonRefuse(Candidature $candidature): RedirectResponse
    {
        $this->addFlash('erreur', 'Jeton de sécurité invalide : réessayez.');

        return $this->redirectToRoute('suivi_detail', ['id' => $candidature->getId()]);
    }

    private function statutReponse(FormInterface $formulaire): Response
    {
        return new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
