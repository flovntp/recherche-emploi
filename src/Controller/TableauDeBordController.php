<?php

declare(strict_types=1);

namespace App\Controller;

use App\Candidature\CandidatureRepository;
use App\Candidature\ChiffresSuivi;
use App\Candidature\StatistiquesSuivi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

/** Écran /tableau-de-bord : chiffres clés (liens vers /suivi filtré), taux et leur définition, graphique des envois par semaine. */
final class TableauDeBordController extends AbstractController
{
    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly ChartBuilderInterface $graphiques,
        private readonly ClockInterface $horloge,
    ) {
    }

    /** La racine mène au tableau de bord (qui renvoie au guidage tant que la configuration est incomplète). */
    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->redirectToRoute('tableau_de_bord');
    }

    #[Route('/tableau-de-bord', name: 'tableau_de_bord', methods: ['GET'])]
    public function index(): Response
    {
        $chiffres = StatistiquesSuivi::calculer($this->candidatures->toutes(), $this->horloge->now());

        return $this->render('tableau_de_bord/index.html.twig', [
            'chiffres' => $chiffres,
            'graphique' => $this->graphique($chiffres),
        ]);
    }

    private function graphique(ChiffresSuivi $chiffres): Chart
    {
        $graphique = $this->graphiques->createChart(Chart::TYPE_BAR);
        $graphique->setData([
            'labels' => array_keys($chiffres->envoyeesParSemaine),
            'datasets' => [[
                'label' => 'Candidatures envoyées',
                'data' => array_values($chiffres->envoyeesParSemaine),
                'backgroundColor' => '#0F6B5F',
            ]],
        ]);
        $graphique->setOptions([
            'maintainAspectRatio' => false,
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ]);

        return $graphique;
    }
}
