<?php

declare(strict_types=1);

namespace App\Tests\Export;

use App\Bibliotheque\GenerateurPdf;
use App\Export\LigneDemarche;
use App\Export\Periode;
use App\Export\Recapitulatif;
use App\Export\RubriqueExport;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Mise en page du récapitulatif PDF. Données fictives. */
final class RecapitulatifPdfTest extends KernelTestCase
{
    private const LIGNES_ESSAYEES = 24;

    /** On fait descendre la deuxième rubrique ligne à ligne, jusqu'à ce qu'elle tombe en bas de page. */
    public function testUnEnTeteDeTableauNeResteJamaisSeulEnBasDePage(): void
    {
        for ($nombre = 1; $nombre <= self::LIGNES_ESSAYEES; ++$nombre) {
            foreach ($this->pages($nombre) as $numero => $texte) {
                self::assertDoesNotMatchRegularExpression('/Contact\s*$/', $texte, sprintf('En-tête seul en bas de la page %d avec %d candidatures.', $numero + 1, $nombre));
            }
        }
    }

    /** @return list<string> le texte de chaque page */
    private function pages(int $candidatures): array
    {
        $maintenant = new \DateTimeImmutable('2026-12-15 10:00:00');
        $lignes = array_fill(0, $candidatures, $this->ligne(RubriqueExport::Candidatures));
        array_push($lignes, $this->ligne(RubriqueExport::Entretiens), $this->ligne(RubriqueExport::Entretiens));
        $recapitulatif = new Recapitulatif(Periode::depuis('mois', null, null, $maintenant), $lignes);
        $pdf = self::getContainer()->get(GenerateurPdf::class)->recapitulatif($recapitulatif, 'Camille Fictive', $maintenant);

        return array_map(static fn (Page $page): string => $page->getText(), (new Parser())->parseContent($pdf)->getPages());
    }

    private function ligne(RubriqueExport $rubrique): LigneDemarche
    {
        return new LigneDemarche($rubrique, new \DateTimeImmutable('2026-12-10 14:30'), RubriqueExport::Entretiens === $rubrique, 'Acme', 'Architecte IA', 'Envoyée', 'Lille', 'Alex Fictif');
    }
}
