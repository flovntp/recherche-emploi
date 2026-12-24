<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\NomsFichiers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NomsFichiersTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string}> */
    public static function nomsDeCv(): iterable
    {
        yield 'exemple du cahier des charges' => ['Architecte IA', 'Camille Exemple', 'CV_ArchitecteIa_CamilleExemple.pdf'];
        yield 'accents et espaces multiples' => ['  Développeur   Sénior ', 'Éloïse  de la Tour', 'CV_DeveloppeurSenior_EloiseDeLaTour.pdf'];
        yield 'caractères spéciaux' => ['Chef/fe de projet (H/F) – « IA »', "Camille O'Exemple-Durand", 'CV_ChefFeDeProjetHFIa_CamilleOExempleDurand.pdf'];
        yield 'ligature' => ['Cœur de métier', 'Camille Exemple', 'CV_CoeurDeMetier_CamilleExemple.pdf'];
        yield 'C++' => ['Développeur C++', 'Camille Exemple', 'CV_DeveloppeurCplusplus_CamilleExemple.pdf'];
        yield 'C#' => ['Développeur C#', 'Camille Exemple', 'CV_DeveloppeurCsharp_CamilleExemple.pdf'];
        yield 'nom absent' => ['Architecte IA', null, 'CV_ArchitecteIa_Candidat.pdf'];
        yield 'métier sans lettre exploitable' => ['***', 'Camille Exemple', 'CV_Metier_CamilleExemple.pdf'];
    }

    #[DataProvider('nomsDeCv')]
    public function testNommageDuCv(string $metier, ?string $nom, string $attendu): void
    {
        $fichier = NomsFichiers::cv($metier, $nom);

        self::assertSame($attendu, $fichier);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_]+\.pdf$/', $fichier);
    }

    public function testLaLettreSuitLeMemeModeleAvecLePrefixeLm(): void
    {
        self::assertSame('LM_ArchitecteIa_CamilleExemple.pdf', NomsFichiers::lettre('Architecte IA', 'Camille Exemple'));
    }

    public function testLeDossierDuMetierEstUnSlugAscii(): void
    {
        self::assertSame('architecte-ia', NomsFichiers::slug('Architecte IA'));
        self::assertSame('developpeur-senior', NomsFichiers::slug(' Développeur  SÉNIOR '));
        self::assertSame('metier', NomsFichiers::slug('../..'));
        self::assertLessThanOrEqual(NomsFichiers::SLUG_MAX, strlen(NomsFichiers::slug(str_repeat('mot ', 80))));
    }
}
