<?php

declare(strict_types=1);

namespace App\Tests\Export;

use App\Export\ErreurPeriode;
use App\Export\Periode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PeriodeTest extends TestCase
{
    private static function jour(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    private static function periode(string $code, ?string $du = null, ?string $au = null, string $maintenant = '2026-12-28 15:30:00'): Periode
    {
        return Periode::depuis($code, $du, $au, new \DateTimeImmutable($maintenant));
    }

    public function testLeMoisCourantVaDuPremierAuDernierJourInclus(): void
    {
        $periode = self::periode('mois');

        self::assertEquals(self::jour('2026-12-01 00:00:00'), $periode->du);
        self::assertEquals(self::jour('2026-12-31 00:00:00'), $periode->au);
        self::assertTrue($periode->contient(self::jour('2026-12-01 00:00:00')));
        self::assertTrue($periode->contient(self::jour('2026-12-31 18:00:00')));
        self::assertFalse($periode->contient(self::jour('2027-01-01 00:00:00')));
        self::assertFalse($periode->contient(self::jour('2026-11-30 23:59:59')));
    }

    public function testLeMoisPrecedentDeJanvierEstDecembreDeLAnneeDAvant(): void
    {
        $periode = self::periode('precedent', maintenant: '2027-01-15 09:00:00');

        self::assertEquals(self::jour('2026-12-01'), $periode->du);
        self::assertEquals(self::jour('2026-12-31'), $periode->au);
    }

    public function testLeMoisPrecedentEnCoursDAnneeEstLeMoisDAvant(): void
    {
        $periode = self::periode('precedent');

        self::assertEquals(self::jour('2026-11-01'), $periode->du);
        self::assertEquals(self::jour('2026-11-30'), $periode->au);
    }

    public function testTrenteJoursComptentAujourdhuiEtLesVingtNeufJoursDAvant(): void
    {
        $periode = self::periode('30');

        self::assertEquals(self::jour('2026-11-29'), $periode->du);
        self::assertEquals(self::jour('2026-12-28'), $periode->au);
    }

    public function testUnCodeInconnuRetombeSurTrenteJours(): void
    {
        $periode = self::periode('nimporte-quoi');

        self::assertEquals(self::jour('2026-11-29'), $periode->du);
        self::assertEquals(self::jour('2026-12-28'), $periode->au);
    }

    public function testDesDatesPersonnaliseesFixentLesBornes(): void
    {
        $periode = self::periode('perso', '2026-10-05', '2026-11-20');

        self::assertEquals(self::jour('2026-10-05'), $periode->du);
        self::assertEquals(self::jour('2026-11-20'), $periode->au);
    }

    public function testLeMemeJourPourLeDebutEtLaFinEstPermis(): void
    {
        $periode = self::periode('perso', '2026-10-05', '2026-10-05');

        self::assertEquals($periode->du, $periode->au);
        self::assertTrue($periode->contient(self::jour('2026-10-05 12:00:00')));
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function datesManquantesOuIllisibles(): iterable
    {
        yield 'début manquant' => [null, '2026-11-20'];
        yield 'fin manquante' => ['2026-10-05', null];
        yield 'les deux manquantes' => [null, null];
        yield 'début vide' => ['', '2026-11-20'];
        yield 'fin illisible' => ['2026-10-05', 'demain'];
        yield 'jour inexistant' => ['2026-02-31', '2026-03-05'];
    }

    #[DataProvider('datesManquantesOuIllisibles')]
    public function testDesDatesPersonnaliseesManquantesOuIllisiblesSontRefusees(?string $du, ?string $au): void
    {
        $this->expectException(ErreurPeriode::class);
        $this->expectExceptionMessage('Choisissez une date de début et une date de fin.');

        self::periode('perso', $du, $au);
    }

    public function testUneFinAvantLeDebutEstRefusee(): void
    {
        $this->expectException(ErreurPeriode::class);
        $this->expectExceptionMessage('La date de début doit précéder la date de fin.');

        self::periode('perso', '2026-11-20', '2026-10-05');
    }

    public function testLeSuffixeDonneLesDeuxDatesDuNomDeFichier(): void
    {
        self::assertSame('2026-12-01-au-2026-12-31', self::periode('mois')->suffixe());
    }

    public function testLesLibellesNommentLeMoisCourantEtLeMoisPrecedent(): void
    {
        $libelles = Periode::libelles(new \DateTimeImmutable('2026-12-28 15:30:00'));

        self::assertSame('Ce mois (décembre 2026)', $libelles['mois']);
        self::assertSame('Mois précédent (novembre 2026)', $libelles['precedent']);
        self::assertArrayHasKey('30', $libelles);
        self::assertArrayHasKey('perso', $libelles);
    }
}
