<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** Fabrique un petit CV PDF fictif (personne « Camille Exemple », entreprise « Acme »), sans dépendance. */
final class CvFictif
{
    public const LIGNES = [
        'Camille Exemple',
        'Developpeuse PHP Symfony',
        'Experience',
        'Acme - Developpeuse back-end - 2019-03 a 2023-06',
        'Migration de l application de facturation vers Symfony.',
        'Competences : PHP, Symfony, Doctrine, SQLite',
        'Formation : Master informatique, Universite Exemple, 2018',
    ];

    public static function contenu(): string
    {
        $flux = "BT /F1 12 Tf 14 TL 50 780 Td\n";
        foreach (self::LIGNES as $ligne) {
            $flux .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ligne).") Tj T*\n";
        }
        $flux .= 'ET';

        return self::assembler([
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($flux), $flux),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ]);
    }

    /** @param list<string> $objets corps des objets 1..n */
    private static function assembler(array $objets): string
    {
        $pdf = "%PDF-1.4\n";
        $positions = [];
        foreach ($objets as $i => $corps) {
            $positions[] = strlen($pdf);
            $pdf .= sprintf("%d 0 obj\n%s\nendobj\n", $i + 1, $corps);
        }
        $debutXref = strlen($pdf);
        $pdf .= sprintf("xref\n0 %d\n0000000000 65535 f \n", count($objets) + 1);
        foreach ($positions as $position) {
            $pdf .= sprintf("%010d 00000 n \n", $position);
        }

        return $pdf.sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objets) + 1, $debutXref);
    }
}
