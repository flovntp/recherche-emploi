<?php

declare(strict_types=1);

namespace App\Controller;

use App\Evenement\ActualisationEvenements;
use App\Evenement\Evenement;
use App\Evenement\EvenementRepository;
use App\Evenement\FranceTravailEvenements;
use App\Evenement\TypeEvenement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran /evenements : événements à venir, onglet « suivis », filtre par type, étoile « suivre ». */
final class EvenementController extends AbstractController
{
    private const JETON = 'evenement';
    private const ONGLET_SUIVIS = 'suivis';

    public function __construct(
        private readonly EvenementRepository $evenements,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/evenements', name: 'evenements', methods: ['GET'])]
    public function index(Request $request, FranceTravailEvenements $source): Response
    {
        $maintenant = $this->horloge->now();
        $type = TypeEvenement::tryFrom((string) $request->query->get('type'));
        $suivis = self::ONGLET_SUIVIS === $request->query->get('onglet');

        return $this->render('evenement/index.html.twig', [
            'evenements' => $this->evenements->aVenir($maintenant, $type, $suivis),
            'types' => TypeEvenement::cases(),
            'type' => $type,
            'onglet' => $suivis ? self::ONGLET_SUIVIS : 'tous',
            'nombreSuivis' => $this->evenements->compterSuivis($maintenant),
            'sourceConfiguree' => $source->estConfiguree(),
        ]);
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
    public function actualiser(Request $request, ActualisationEvenements $actualisation): RedirectResponse
    {
        if ($this->isCsrfTokenValid(self::JETON, (string) $request->request->get('_token'))) {
            set_time_limit(0);
            $bilan = $actualisation->actualiser();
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
