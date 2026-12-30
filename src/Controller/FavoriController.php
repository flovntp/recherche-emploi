<?php

declare(strict_types=1);

namespace App\Controller;

use App\Candidature\AjouteurAuSuivi;
use App\Candidature\RapprochementSuivi;
use App\Devise\SalaireAffiche;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use App\Offre\RegistreSources;
use App\Offre\RetourCarte;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboBundle;

/**
 * Favoris : le cœur d'une offre et l'écran /favoris. Depuis la page (Turbo), seuls le cœur et le compteur changent ; sur
 * /favoris, une offre dont on retire le cœur reste donc affichée jusqu'au prochain chargement, pour pouvoir se raviser.
 * Mettre en favori ajoute aussi l'offre au suivi (« À envoyer ») ; retirer le cœur ne touche pas au suivi.
 */
final class FavoriController extends AbstractController
{
    public function __construct(
        private readonly OffreRepository $offres,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly RetourCarte $retourCarte,
    ) {
    }

    #[Route('/favoris', name: 'favoris', methods: ['GET'])]
    public function index(AnalyseConcordanceRepository $analyses, SalaireAffiche $salaires, RegistreSources $sources, RapprochementSuivi $rapprochement): Response
    {
        $favoris = $this->offres->favoris();
        $this->offres->chargerLiens($favoris);

        return $this->render('offre/favoris.html.twig', [
            'offres' => $favoris,
            'analyses' => $analyses->parOffres($favoris),
            'salaires' => $salaires->textes($favoris),
            'sources' => $sources->noms(),
            ...$rapprochement->pour($favoris),
        ]);
    }

    /** « favori » dit l'état voulu (1 ou 0), et non « l'inverse » : un double envoi ne change rien. */
    #[Route('/offres/{id}/favori', name: 'offre_favori', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changer(Request $request, Offre $offre, AjouteurAuSuivi $suivi, RechercheRepository $recherches): Response
    {
        if (!$this->isCsrfTokenValid('offre-'.$offre->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirect($this->retourCarte->adresse($request, $offre->getId()) ?? $this->generateUrl('offres'));
        }
        if ($request->request->getBoolean('favori')) {
            $offre->mettreEnFavori($this->horloge->now());
            $suivi->ajouter($offre);
        } else {
            $offre->retirerDesFavoris();
        }
        $this->em->flush();
        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

            return $this->render('offre/_favori.stream.html.twig', [
                'offre' => $offre,
                'nombreFavoris' => $this->offres->nombreFavoris(),
                'depuis' => RetourCarte::depuis($request),
                'recherche' => $recherches->find($request->request->getInt('recherche')),
            ]);
        }

        return $this->redirect($this->retourCarte->adresse($request, $offre->getId()) ?? $this->generateUrl('offres').'#offre-'.$offre->getId());
    }
}
