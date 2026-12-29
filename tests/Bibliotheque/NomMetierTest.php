<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\BibliothequeCv;
use App\Bibliotheque\NomMetier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Le nom de métier proposé pour créer un CV de base se déduit de l'intitulé de l'offre. */
final class NomMetierTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function intitules(): iterable
    {
        yield 'H/F à la fin' => ['Développeur PHP H/F', 'Développeur PHP'];
        yield '(H/F) entre parenthèses' => ['Développeur PHP (H/F)', 'Développeur PHP'];
        yield '(F/H) entre parenthèses' => ['Développeur PHP (F/H)', 'Développeur PHP'];
        yield '(H/F/X)' => ['Chef de projet (H/F/X)', 'Chef de projet'];
        yield 'h/f en minuscules' => ['Architecte IA h/f', 'Architecte IA'];
        yield 'F/H au milieu' => ['Ingénieur F/H Symfony', 'Ingénieur Symfony'];
        yield 'espaces en trop' => ['  Développeur   PHP  (H/F) ', 'Développeur PHP'];
        yield 'sans mention' => ['Développeur PHP', 'Développeur PHP'];
    }

    #[DataProvider('intitules')]
    public function testLaMentionHommeFemmeEstRetiree(string $intitule, string $attendu): void
    {
        self::assertSame($attendu, NomMetier::depuisIntitule($intitule));
    }

    public function testCEtCPlusPlusRestentIntacts(): void
    {
        self::assertSame('Développeur C/C++', NomMetier::depuisIntitule('Développeur C/C++'));
        self::assertSame('Ingénieur C/C++ embarqué', NomMetier::depuisIntitule('Ingénieur C/C++ embarqué (H/F)'));
    }

    public function testUnIntituleTropLongEstRaccourciALaLimiteDesLibelles(): void
    {
        $nom = NomMetier::depuisIntitule(str_repeat('Développeur ', 40).'(H/F)');

        self::assertLessThanOrEqual(BibliothequeCv::LIBELLE_MAX, mb_strlen($nom));
        self::assertStringStartsWith('Développeur', $nom);
    }

    #[DataProvider('intitulesSansMetier')]
    public function testLeNomNEstJamaisVide(string $intitule): void
    {
        self::assertNotSame('', NomMetier::depuisIntitule($intitule));
    }

    /** @return iterable<string, array{string}> */
    public static function intitulesSansMetier(): iterable
    {
        yield 'uniquement la mention' => ['(H/F)'];
        yield 'mention nue' => ['H/F'];
        yield 'mention entre crochets' => ['[F/H]'];
    }
}
