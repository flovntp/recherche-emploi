<?php

declare(strict_types=1);

namespace App\Controller;

use App\Devise\SalaireAffiche;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\FiltreOffres;
use App\Offre\FiltreOffresType;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use App\Offre\RegistreSources;
use App\Offre\SuiviVisites;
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
    ) {
    }

    #[Route('/offres', name: 'offres', methods: ['GET'])]
    public function index(Request $request, RechercheRepository $recherches, RouterInterface $routeur): Response
    {
        $reference = $this->visites->ouvrirListe($this->horloge->now());
        $filtre = new FiltreOffres();
        $filtre->recherche = $request->query->getInt('recherche') ?: null; // lien des notifications : /offres?recherche=ID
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
        $analyses = $this->analyses->parOffres($liste);
        if ($filtre->masquerSousSeuil) {
            $liste = $this->filtresRecherche->sansSousLeSeuil($liste, $analyses, $seuil);
        }

        return $this->render('offre/index.html.twig', [
            'formulaire' => $formulaire,
            'offres' => $liste,
            'analyses' => array_intersect_key($analyses, array_flip(array_map(static fn (Offre $o): ?int => $o->getId(), $liste))),
            'salaires' => $this->salaireAffiche->textes($liste),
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

    /** Depuis la page (Turbo), la carte est retirée de la liste sans rechargement ; sinon, retour à la liste avec un message. */
    private function changer(Request $request, Offre $offre, bool $ecartee, string $message): Response
    {
        $retour = $this->redirectToRoute('offres', $ecartee ? [] : ['ecartees' => 1, 'masquerExpirees' => 1]);
        if (!$this->isCsrfTokenValid('offre-'.$offre->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');

            return $retour;
        }
        $offre->setEcartee($ecartee);
        $this->em->flush();
        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

            return $this->render('offre/_retiree.stream.html.twig', ['idOffre' => $offre->getId(), 'nombreFavoris' => $this->offres->nombreFavoris()]);
        }
        $this->addFlash('succes', $message);

        return $retour;
    }
}
