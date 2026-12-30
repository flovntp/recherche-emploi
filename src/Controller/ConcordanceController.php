<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ia\ErreurFournisseur;
use App\Offre\Concordance\AjouteurCompetence;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\Concordance\EvaluateurConcordanceIa;
use App\Offre\Offre;
use App\Offre\RetourCarte;
use App\Recherche\FiltresRecherche;
use App\Recherche\RechercheRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboBundle;

/**
 * Actions de la concordance sur l'écran /offres : calcul à la demande et ajout d'une compétence au profil. Depuis la page
 * (Turbo), la réponse est un Turbo Stream : seule l'offre concernée change, la page garde sa position et ses offres
 * dépliées, en cas d'erreur aussi. Sans Turbo : message flash et retour à la liste, ou à l'écran nommé par « depuis ».
 * Sert aussi le détail d'une concordance, chargé dans son cadre Turbo à l'ouverture du panneau.
 */
final class ConcordanceController extends AbstractController
{
    private const MESSAGE_JETON = 'Jeton de sécurité invalide, réessayez.';

    public function __construct(
        private readonly EvaluateurConcordanceIa $evaluateur,
        private readonly AjouteurCompetence $ajouteur,
        private readonly RechercheRepository $recherches,
        private readonly FiltresRecherche $filtres,
        private readonly RetourCarte $retourCarte,
    ) {
    }

    #[Route('/offres/{id}/concordance', name: 'offre_concordance_calculer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function calculer(Request $request, Offre $offre): Response
    {
        if (!$this->isCsrfTokenValid('concordance'.$offre->getId(), (string) $request->request->get('_token'))) {
            return $this->erreur($request, $offre->getId(), self::MESSAGE_JETON, Response::HTTP_FORBIDDEN);
        }
        set_time_limit(0); // l'IA peut mettre une à deux minutes : seul son propre délai s'applique
        try {
            $analyse = $this->evaluateur->recalculer($offre);
        } catch (ErreurFournisseur $e) {
            // 502 : la notification de l'action longue annonce un échec, pas « terminé »
            return $this->erreur($request, $offre->getId(), $e->getMessage(), Response::HTTP_BAD_GATEWAY);
        }
        if ($this->attendUnFlux($request)) {
            return $this->fluxCalcule($request, $offre, $analyse);
        }
        $this->addFlash('succes', sprintf('Concordance calculée : %d %%.', $analyse->getScore()));

        return $this->retour($request, $offre->getId());
    }

    /** Lecture seule, et pas une visite de la liste. Hors d'un cadre Turbo, la page de l'offre affiche le détail en entier. */
    #[Route('/offres/{id}/concordance', name: 'offre_concordance_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(Request $request, Offre $offre, AnalyseConcordanceRepository $analyses): Response
    {
        $id = $request->query->getInt('recherche');
        $recherche = $id > 0 ? $this->recherches->find($id) : null;
        if (!$request->headers->has('Turbo-Frame')) {
            $parametres = null === $recherche ? [] : ['recherche' => $id];

            return $this->redirectToRoute('offre', ['id' => $offre->getId()] + $parametres);
        }
        $analyse = $analyses->pourOffre($offre) ?? throw $this->createNotFoundException();

        return $this->render('offre/_concordance_cadre.html.twig', [
            'offre' => $offre,
            'analyse' => $analyse,
            'recherche' => $recherche,
            'sous_seuil' => $this->filtres->sousLeSeuil($recherche?->getSeuilConcordance(), $analyse->getScore()),
            'actionsConcordance' => true,
            'depuis' => RetourCarte::ecran($request->query->all()['depuis'] ?? null),
        ]);
    }

    /** En Turbo Stream, la compétence passe à « Ajoutée » sur chaque offre affichée. */
    #[Route('/profil/competences', name: 'profil_competence_ajouter', methods: ['POST'])]
    public function ajouterCompetence(Request $request): Response
    {
        $offre = $request->request->getInt('offre') ?: null;
        if (!$this->isCsrfTokenValid('competence', (string) $request->request->get('_token'))) {
            return $this->erreur($request, $offre, self::MESSAGE_JETON, Response::HTTP_FORBIDDEN);
        }
        $libelle = $this->ajouteur->ajouter((string) $request->request->get('competence'));
        if (null === $libelle) {
            return $this->erreur($request, $offre, 'Indiquez la compétence à ajouter.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->attendUnFlux($request)) {
            return $this->render('offre/_competence_ajoutee.stream.html.twig', ['libelle' => $libelle, 'depuis' => RetourCarte::depuis($request)]);
        }
        $this->addFlash('succes', sprintf('« %s » ajoutée à votre profil.', $libelle));

        return $this->retour($request, $offre);
    }

    private function attendUnFlux(Request $request): bool
    {
        if (TurboBundle::STREAM_FORMAT !== $request->getPreferredFormat()) {
            return false;
        }
        $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

        return true;
    }

    private function fluxCalcule(Request $request, Offre $offre, AnalyseConcordance $analyse): Response
    {
        $id = $this->rechercheAffichee($request);
        $recherche = $id > 0 ? $this->recherches->find($id) : null;

        return $this->render('offre/_concordance_calculee.stream.html.twig', [
            'offre' => $offre,
            'analyse' => $analyse,
            'recherche' => $recherche,
            'sous_seuil' => $this->filtres->sousLeSeuil($recherche?->getSeuilConcordance(), $analyse->getScore()),
            'actionsConcordance' => true,
            'recalculee' => true,
            'depuis' => RetourCarte::depuis($request),
        ]);
    }

    private function erreur(Request $request, ?int $offre, string $message, int $statut): Response
    {
        if (null !== $offre && $this->attendUnFlux($request)) {
            $variables = ['offreId' => $offre, 'message' => $message, 'depuis' => RetourCarte::depuis($request)];

            return $this->render('offre/_concordance_erreur.stream.html.twig', $variables, new Response(status: $statut));
        }
        $this->addFlash('erreur', $message);

        return $this->retour($request, $offre);
    }

    private function retour(Request $request, ?int $offre): RedirectResponse
    {
        $ailleurs = $this->retourCarte->adresse($request, $offre);
        if (null !== $ailleurs) {
            return $this->redirect($ailleurs);
        }
        $recherche = $this->rechercheAffichee($request);
        $parametres = $recherche > 0 ? ['recherche' => $recherche] : [];

        return $this->redirect($this->generateUrl('offres', $parametres).(null === $offre ? '' : '#offre-'.$offre));
    }

    /**
     * La recherche affichée (0 si aucune) : lue dans le formulaire, sinon dans l'adresse de la page d'origine (Referer).
     * Seul l'entier de « recherche » est repris : jamais une adresse venue de la requête.
     */
    private function rechercheAffichee(Request $request): int
    {
        $recherche = $request->request->getInt('recherche');
        if (0 !== $recherche) {
            return $recherche;
        }
        parse_str((string) parse_url((string) $request->headers->get('Referer'), \PHP_URL_QUERY), $requete);

        return is_numeric($requete['recherche'] ?? null) ? (int) $requete['recherche'] : 0;
    }
}
