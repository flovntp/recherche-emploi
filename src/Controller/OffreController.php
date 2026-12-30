<?php

declare(strict_types=1);

namespace App\Controller;

use App\Candidature\RapprochementSuivi;
use App\Devise\SalaireAffiche;
use App\Devise\TriSalaire;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\FiltreOffres;
use App\Offre\FiltreOffresType;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use App\Offre\RegistreSources;
use App\Offre\RetourCarte;
use App\Offre\SuiviVisites;
use App\Offre\TriOffres;
use App\Recherche\FiltresRecherche;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\UX\Turbo\TurboBundle;

/**
 * Écran /offres : liste filtrée (formulaire GET), écarter / rétablir.
 * Le bouton « Postuler » pointe vers /offres/{id}/postuler, route du lot « Postuler ».
 */
final class OffreController extends AbstractController
{
    public function __construct(
        private readonly OffreRepository $offres,
        private readonly RegistreSources $sources,
        private readonly SuiviVisites $visites,
        private readonly ClockInterface $horloge,
        private readonly EntityManagerInterface $em,
        private readonly AnalyseConcordanceRepository $analyses,
        private readonly FiltresRecherche $filtresRecherche,
        private readonly SalaireAffiche $salaireAffiche,
        private readonly RetourCarte $retourCarte,
        private readonly TriSalaire $triSalaire,
        private readonly RapprochementSuivi $rapprochement,
    ) {
    }

    #[Route('/offres', name: 'offres', methods: ['GET'])]
    public function index(Request $request, RechercheRepository $recherches, RouterInterface $routeur): Response
    {
        $reference = $this->visites->ouvrirListe($this->horloge->now());
        $filtre = new FiltreOffres();
        $filtre->recherche = $request->query->getInt('recherche') ?: null; // lien d'une notification de plusieurs offres : /offres?recherche=ID
        $recherche = null === $filtre->recherche ? null : $recherches->find($filtre->recherche);
        $seuil = $recherche?->getSeuilConcordance();
        $this->proposerMasquageParDefaut($request, $recherche);
        $formulaire = $this->createForm(FiltreOffresType::class, $filtre, [
            'sources' => $this->sources->noms(),
            'contrats' => $this->offres->contrats(),
            'avec_seuil' => null !== $seuil,
        ]);
        $formulaire->handleRequest($request);
        $liste = !$formulaire->isSubmitted() || $formulaire->isValid() ? $this->offres->rechercher($filtre, $reference) : [];
        $liste = $this->filtrerSalaire($liste, null === $recherche ? $recherches->toutes() : [$recherche]);
        $liste = TriOffres::Salaire === $filtre->tri ? array_slice($this->triSalaire->trier($liste), 0, OffreRepository::LIMITE) : $liste;
        $analyses = $this->analyses->parOffres($liste);
        if ($filtre->masquerSousSeuil) {
            $liste = $this->filtresRecherche->sansSousLeSeuil($liste, $analyses, $seuil);
        }
        $this->offres->chargerLiens($liste);

        return $this->render('offre/index.html.twig', [
            'formulaire' => $formulaire,
            'offres' => $liste,
            'analyses' => array_intersect_key($analyses, array_flip(array_map(static fn (Offre $o): ?int => $o->getId(), $liste))),
            'salaires' => $this->salaireAffiche->textes($liste),
            ...$this->rapprochement->pour($liste),
            'reference' => $reference,
            'sources' => $this->sources->noms(),
            'sourceEnZoneConfiguree' => $this->sources->aUneSourceEnZone(),
            'aucuneRecherche' => [] === $recherches->toutes(),
            'ecartees' => $filtre->ecartees,
            'nombreFavoris' => $this->offres->nombreFavoris(),
            'filtresActifs' => $filtre->nombreActifs(),
            'recherche' => $recherche,
            'actionsConcordance' => $this->actionsConcordanceDisponibles($routeur),
        ]);
    }

    /** Une seule offre : l'arrivée d'une notification. « recherche » dit seulement où mène le chevron de retour ; inconnue, ce sont toutes les offres. */
    #[Route('/offres/{id}', name: 'offre', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(Request $request, Offre $offre, RechercheRepository $recherches, RouterInterface $routeur): Response
    {
        $id = $request->query->getInt('recherche');
        $recherche = $id > 0 ? $recherches->find($id) : null;
        $analyse = $this->analyses->parOffres([$offre])[$offre->getId()] ?? null;

        return $this->render('offre/detail.html.twig', [
            'offre' => $offre,
            'recherche' => $recherche,
            'analyse' => $analyse,
            'sous_seuil' => $this->filtresRecherche->sousLeSeuil($recherche?->getSeuilConcordance(), $analyse?->getScore()),
            'salaires' => $this->salaireAffiche->textes([$offre]),
            ...$this->rapprochement->pour([$offre]),
            'sources' => $this->sources->noms(),
            'actionsConcordance' => $this->actionsConcordanceDisponibles($routeur),
        ]);
    }

    /**
     * Filtre de salaire des recherches (R52) : pour une recherche, le sien ; sans recherche choisie, une offre reste si elle
     * passe celui d'au moins une recherche (sans recherche du tout, rien n'est filtré).
     *
     * @param list<Offre>     $liste
     * @param list<Recherche> $recherches
     *
     * @return list<Offre>
     */
    private function filtrerSalaire(array $liste, array $recherches): array
    {
        if ([] === $recherches) {
            return $liste;
        }

        return array_values(array_filter($liste, function (Offre $offre) use ($recherches): bool {
            foreach ($recherches as $recherche) {
                if ($this->filtresRecherche->passeLeSalaire($recherche, $offre)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * Un formulaire GET est toujours « envoyé » et une case décochée est absente de l'adresse : à l'arrivée sur la page (le
     * champ « texte » manque encore), on coche donc la case si la recherche masque les offres sous son seuil. Une fois le
     * formulaire envoyé, la case décide (décochée : les offres sous le seuil reviennent, signalées).
     */
    private function proposerMasquageParDefaut(Request $request, ?Recherche $recherche): void
    {
        if (null !== $recherche && $recherche->isMasquerSousSeuil() && !$request->query->has('texte') && !$request->query->has('masquerSousSeuil')) {
            $request->query->set('masquerSousSeuil', '1');
        }
    }

    /** Vrai quand les routes de calcul de concordance et d'ajout de compétence existent (autre lot) : le gabarit n'affiche leurs boutons qu'alors. */
    private function actionsConcordanceDisponibles(RouterInterface $routeur): bool
    {
        $routes = $routeur->getRouteCollection();

        return null !== $routes->get('offre_concordance_calculer') && null !== $routes->get('profil_competence_ajouter');
    }

    #[Route('/offres/{id}/ecarter', name: 'offre_ecarter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ecarter(Request $request, Offre $offre): Response
    {
        return $this->changer($request, $offre, true, 'Offre écartée.');
    }

    #[Route('/offres/{id}/retablir', name: 'offre_retablir', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retablir(Request $request, Offre $offre): Response
    {
        return $this->changer($request, $offre, false, 'Offre rétablie.');
    }

    /** Depuis une liste (Turbo), la carte est retirée sans rechargement. Depuis sa propre page, l'offre écartée ramène à la recherche, et rétablie elle reste affichée. */
    private function changer(Request $request, Offre $offre, bool $ecartee, string $message): Response
    {
        $page = RetourCarte::OFFRE === RetourCarte::depuis($request) ? $this->retourCarte->adresse($request, $offre->getId()) : null;
        if (!$this->isCsrfTokenValid('offre-'.$offre->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirect($page ?? $this->adresseListe($request, $ecartee));
        }
        $offre->setEcartee($ecartee);
        $this->em->flush();
        if (null === $page && TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

            return $this->render('offre/_retiree.stream.html.twig', ['idOffre' => $offre->getId(), 'nombreFavoris' => $this->offres->nombreFavoris()]);
        }
        $this->addFlash('succes', $message);

        return $this->redirect(null !== $page && !$ecartee ? $page : $this->adresseListe($request, $ecartee));
    }

    private function adresseListe(Request $request, bool $ecartee): string
    {
        if (!$ecartee) {
            return $this->generateUrl('offres', ['ecartees' => 1, 'masquerExpirees' => 1]);
        }
        $recherche = $request->request->getInt('recherche');

        return $this->generateUrl('offres', $recherche > 0 ? ['recherche' => $recherche] : []);
    }
}
