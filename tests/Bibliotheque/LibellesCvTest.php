<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\LibellesCv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LibellesCvTest extends TestCase
{
    /** @return iterable<string, array{?string, string, string}> */
    public static function langues(): iterable
    {
        yield 'nom français' => ['anglais', 'Skills', 'Experience'];
        yield 'code' => ['en', 'Skills', 'Experience'];
        yield 'code régional' => ['en-US', 'Skills', 'Experience'];
        yield 'nom anglais' => ['English', 'Skills', 'Experience'];
        yield 'français' => ['fr', 'Compétences', 'Expériences'];
        yield 'inconnu' => ['allemand', 'Compétences', 'Expériences'];
        yield 'absent' => [null, 'Compétences', 'Expériences'];
    }

    #[DataProvider('langues')]
    public function testLesRubriquesSuiventLaLangue(?string $langue, string $competences, string $experiences): void
    {
        $libelles = LibellesCv::pour($langue);

        self::assertSame($competences, $libelles['competences']);
        self::assertSame($experiences, $libelles['experiences']);
    }
}
