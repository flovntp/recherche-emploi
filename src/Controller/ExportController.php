<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bibliotheque\GenerateurPdf;
use App\Export\ChoixExport;
use App\Export\ErreurPeriode;
use App\Export\ExportCsvDemarches;
use App\Export\Periode;
use App\Export\RassembleurDemarches;
use App\Export\Recapitulatif;
use App\Export\RubriqueExport;
use App\Profil\StockProfil;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page Exports : les démarches d'une période, en CSV et en PDF, pour le conseiller France Travail. */
final class ExportController extends AbstractController
{
    public function __construct(
        private readonly RassembleurDemarches $rassembleur,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/exports', name: 'exports', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $choix = ChoixExport::depuisRequete($request);
        $recapitulatif = null;
        $erreur = null;
        try {
            $recapitulatif = $this->rassembleur->rassembler($this->periode($choix), RubriqueExport::cases());
        } catch (ErreurPeriode $e) {
            $erreur = $e->getMessage();
        }
        $nombres = [];
        $total = 0;
        foreach (RubriqueExport::cases() as $rubrique) {
            $nombres[$rubrique->value] = $recapitulatif?->nombre($rubrique) ?? 0;
            $total += $choix->contient($rubrique) ? $nombres[$rubrique->value] : 0;
        }

        return $this->render('export/index.html.twig', [
            'choix' => $choix,
            'periode' => $recapitulatif?->periode,
            'periodes' => Periode::libelles($this->horloge->now()),
            'rubriques' => RubriqueExport::cases(),
            'nombres' => $nombres,
            'total' => $total,
            'erreur' => $erreur,
            'sans_date' => $this->rassembleur->envoyeesSansDate(),
            'suivi_vide' => $this->rassembleur->suiviVide(),
        ], new Response(status: null === $erreur ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/exports/demarches.csv', name: 'exports_csv', methods: ['GET'])]
    public function csv(Request $request): Response
    {
        return $this->telecharger($request, 'demarches-%s.csv', 'text/csv; charset=UTF-8', ExportCsvDemarches::contenu(...));
    }

    #[Route('/exports/recapitulatif.pdf', name: 'exports_pdf', methods: ['GET'])]
    public function pdf(Request $request, GenerateurPdf $generateur, StockProfil $profils): Response
    {
        return $this->telecharger($request, 'recapitulatif-%s.pdf', 'application/pdf', fn (Recapitulatif $r): string => $generateur->recapitulatif(
            $r,
            $profils->charger()->getNomComplet(),
            $this->horloge->now(),
        ));
    }

    /**
     * Le fichier demandé, ou le retour à la page avec l'explication quand il n'y a rien à y mettre.
     *
     * @param string                          $nom    modèle du nom de fichier, où %s reçoit la période
     * @param \Closure(Recapitulatif): string $rendre
     */
    private function telecharger(Request $request, string $nom, string $type, \Closure $rendre): Response
    {
        $choix = ChoixExport::depuisRequete($request);
        try {
            $recapitulatif = $this->rassembleur->rassembler($this->periode($choix), $choix->rubriques);
        } catch (ErreurPeriode $e) {
            return $this->refuser($choix, $e->getMessage());
        }
        if (0 === $recapitulatif->total()) {
            return $this->refuser($choix, [] === $choix->rubriques
                ? 'Cochez au moins une rubrique à exporter.'
                : 'Aucune démarche à exporter sur cette période : choisissez d\'autres dates ou d\'autres rubriques.');
        }

        return new Response($rendre($recapitulatif), Response::HTTP_OK, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf($nom, $recapitulatif->periode->suffixe())),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function periode(ChoixExport $choix): Periode
    {
        return Periode::depuis($choix->periode, $choix->du, $choix->au, $this->horloge->now());
    }

    private function refuser(ChoixExport $choix, string $message): Response
    {
        $this->addFlash('erreur', $message);

        return $this->redirectToRoute('exports', $choix->parametres());
    }
}
