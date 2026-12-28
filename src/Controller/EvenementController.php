<?php

declare(strict_types=1);

namespace App\Controller;

use App\Evenement\ActualisationEvenements;
use App\Evenement\ChoixVille;
use App\Evenement\Evenement;
use App\Evenement\EvenementRepository;
use App\Evenement\FranceTravailEvenements;
use App\Evenement\TypeEvenement;
use App\Offre\ErreurSource;
use App\Profil\StockProfil;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran /evenements : événements à venir, onglet « suivis », filtre par type, étoile « suivre », ville. */
final class EvenementController extends AbstractController
{
    private const JETON = 'evenement';
    private const ONGLET_SUIVIS = 'suivis';

    public function __construct(
        private readonly EvenementRepository $evenements,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
        private readonly FranceTravailEvenements $source,
        private readonly ActualisationEvenements $actualisation,
        private readonly StockProfil $profil,
    ) {
    }

    #[Route('/evenements', name: 'evenements', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->ecran($request);
    }

    /** Une erreur se lit sous le champ, avec la saisie conservée. */
    #[Route('/evenements/ville', name: 'evenements_ville', methods: ['POST'])]
    public function ville(Request $request, ChoixVille $choix): Response
    {
        $saisie = (string) $request->request->get('ville');
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            return $this->ecran($request, $saisie, 'Jeton de sécurité invalide, réessayez.');
        }
        set_time_limit(0);
        try {
            $resultat = $choix->choisir($saisie);
        } catch (ErreurSource $e) {
            return $this->ecran($request, $saisie, $e->getMessage());
        }
        $this->addFlash('succes', sprintf('Événements autour de %s : %d trouvé(s).', $resultat['ville'], $resultat['trouves']));

        return $this->redirectToRoute('evenements');
    }

    private function ecran(Request $request, ?string $villeSaisie = null, ?string $erreurVille = null): Response
    {
        $maintenant = $this->horloge->now();
        $type = TypeEvenement::tryFrom((string) $request->query->get('type'));
        $zones = $this->actualisation->zones();
        $suivis = self::ONGLET_SUIVIS === $request->query->get('onglet');

        return $this->render('evenement/index.html.twig', [
            'evenements' => $this->evenements->aVenir($maintenant, $type, $suivis),
            'types' => TypeEvenement::cases(),
            'type' => $type,
            'onglet' => $suivis ? self::ONGLET_SUIVIS : 'tous',
            'nombreSuivis' => $this->evenements->compterSuivis($maintenant),
            'sourceConfiguree' => $this->source->estConfiguree(),
            'zones' => $zones,
            'rayonParDefaut' => FranceTravailEvenements::DEFAUT_RAYON_KM,
            'villeSaisie' => $villeSaisie ?? $zones[0][0] ?? $this->profil->lire()->getVille(),
            'erreurVille' => $erreurVille,
        ], new Response(status: null === $erreurVille ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/evenements/{id}/suivre', name: 'evenement_suivre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function suivre(Request $request, Evenement $evenement): RedirectResponse
    {
        if ($this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            $evenement->setSuivi(!$evenement->isSuivi());
            $this->em->flush();
        } else {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, réessayez.');
        }

        return $this->redirectToRoute('evenements', array_filter([
            'type' => $request->request->get('type'),
            'onglet' => $request->request->get('onglet'),
        ]));
    }

    #[Route('/evenements/actualiser', name: 'evenements_actualiser', methods: ['POST'])]
    public function actualiser(Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            set_time_limit(0);
            $bilan = $this->actualisation->actualiser();
            if ([] === $bilan['erreurs']) {
                $this->addFlash('succes', sprintf('%d nouvel(s) événement(s) trouvé(s).', $bilan['crees']));
            }
            foreach ($bilan['erreurs'] as $erreur) {
                $this->addFlash('erreur', $erreur);
            }
        }

        return $this->redirectToRoute('evenements');
    }
}
