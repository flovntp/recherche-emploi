<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Export\Recapitulatif;
use App\Offre\Offre;
use App\Profil\Profil;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/** Produit les PDF (CV, lettre, récapitulatif des démarches) avec dompdf : police DejaVu pour garder les accents, aucune ressource distante. */
class GenerateurPdf
{
    public const POLICE = 'DejaVu Sans';

    public function __construct(
        private readonly Environment $twig,
        private readonly string $dossierCache,
    ) {
    }

    public function cv(ContenuCv $contenu, Profil $profil, ?string $langue = null): string
    {
        return $this->pdf($this->twig->render('bibliotheque/pdf_cv.html.twig', [
            'contenu' => $contenu, 'profil' => $profil, 'libelles' => LibellesCv::pour($langue),
        ]));
    }

    public function lettre(string $texte, Profil $profil, Offre $offre, \DateTimeImmutable $le, ?string $langue = null): string
    {
        return $this->pdf($this->twig->render('bibliotheque/pdf_lettre.html.twig', [
            'texte' => $texte, 'profil' => $profil, 'offre' => $offre, 'date' => $le, 'libelles' => LibellesCv::pour($langue),
        ]));
    }

    public function recapitulatif(Recapitulatif $r, ?string $nom, \DateTimeImmutable $editeLe): string
    {
        return $this->pdf($this->twig->render('export/pdf_recapitulatif.html.twig', [
            'recapitulatif' => $r, 'nom' => $nom, 'edite_le' => $editeLe,
        ]));
    }

    private function pdf(string $html): string
    {
        (new Filesystem())->mkdir($this->dossierCache);
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', self::POLICE);
        $options->set('tempDir', $this->dossierCache);
        $options->set('fontCache', $this->dossierCache);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
