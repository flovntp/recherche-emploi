<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Filesystem\Filesystem;

/** Fabrique, avec dompdf, un PDF fictif façon « Enregistrer au format PDF » de LinkedIn (personne « Camille Exemple », entreprises fictives). */
final class ExportLinkedinFictif
{
    private const HTML = <<<'HTML'
        <html><body style="font-family: 'DejaVu Sans'; font-size: 11px">
        <h1>Camille Exemple</h1>
        <p>Développeuse web · Exempleville, France</p>
        <h2>Coordonnées</h2>
        <p>www.exemple.org/in/camille-exemple (LinkedIn)</p>
        <h2>Principales compétences</h2>
        <p>PHP</p><p>Symfony</p><p>Intégration d'IA</p>
        <h2>Languages</h2>
        <p>Français (Native or Bilingual)</p><p>Anglais (Professional Working)</p>
        <h2>Résumé</h2>
        <p>Développeuse web passionnée par la qualité logicielle et l'intégration d'outils d'IA dans les applications métier.</p>
        <h2>Expérience</h2>
        <h3>Acme</h3>
        <p>Développeuse back-end</p>
        <p>mars 2019 - Present (7 ans 9 mois)</p>
        <p>Exempleville</p>
        <p>Migration de l'application de facturation vers Symfony.</p>
        <h3>Globex Exemple</h3>
        <p>Développeuse web junior</p>
        <p>septembre 2016 - février 2019 (2 ans 6 mois)</p>
        <h2>Formation</h2>
        <h3>Université Exemple</h3>
        <p>Master, Informatique · (2013 - 2018)</p>
        </body></html>
        HTML;

    /** @param string $dossierCache dossier temporaire du cache des polices de dompdf (jamais vendor/) */
    public static function contenu(string $dossierCache): string
    {
        (new Filesystem())->mkdir($dossierCache);
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('tempDir', $dossierCache);
        $options->set('fontCache', $dossierCache);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(self::HTML, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
