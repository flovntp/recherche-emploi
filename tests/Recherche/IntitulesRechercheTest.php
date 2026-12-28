<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Recherche\Recherche;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Découpage des postes tapés dans une recherche : un seul texte peut en contenir plusieurs. */
final class IntitulesRechercheTest extends TestCase
{
    /**
     * @param list<string> $saisis
     * @param list<string> $attendus
     */
    #[DataProvider('saisies')]
    public function testLesPostesTapesEnsembleSontSepares(array $saisis, array $attendus): void
    {
        $recherche = new Recherche();
        $recherche->setIntitules($saisis);

        self::assertSame($attendus, $recherche->getIntitules());
    }

    /** @return iterable<string, array{list<string>, list<string>}> */
    public static function saisies(): iterable
    {
        yield 'virgules' => [['dev PHP, dev Symfony,'], ['dev PHP', 'dev Symfony']];
        yield 'points-virgules et lignes' => [["dev PHP; dev Symfony\r\nlead PHP"], ['dev PHP', 'dev Symfony', 'lead PHP']];
        yield 'mot ou, mot or' => [['dev PHP OU dev Symfony or PHP developer'], ['dev PHP', 'dev Symfony', 'PHP developer']];
        yield 'virgule puis ou' => [["dev PHP, ou dev Symfony,\nou lead PHP"], ['dev PHP', 'dev Symfony', 'lead PHP']];
        yield 'liste déjà séparée, doublon' => [['dev PHP', ' Dev php ', ''], ['dev PHP']];
        yield 'ou et or dans un mot, barre oblique' => [['Couvreur H/F', 'Orthophoniste', 'Développeur C/C++'], ['Couvreur H/F', 'Orthophoniste', 'Développeur C/C++']];
        yield 'rien' => [[" \n , "], []];
    }
}
