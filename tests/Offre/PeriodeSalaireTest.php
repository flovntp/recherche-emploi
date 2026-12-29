<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\PeriodeSalaire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Période d'un montant en euros que la source n'a pas précisée : devinée par son ordre de grandeur et par l'annonce. */
final class PeriodeSalaireTest extends TestCase
{
    /** @return iterable<string, array{PeriodeSalaire, float, 2?: string}> attendu, montant, annonce */
    public static function montants(): iterable
    {
        yield '10 000 est annuel' => [PeriodeSalaire::Annuelle, 10000.0];
        yield '9 999 est mensuel' => [PeriodeSalaire::Mensuelle, 9999.0];
        yield '1 500 est mensuel' => [PeriodeSalaire::Mensuelle, 1500.0];
        yield '1 499 sans indice est inconnu' => [PeriodeSalaire::Inconnue, 1499.0];
        yield '510 sans indice est inconnu' => [PeriodeSalaire::Inconnue, 510.0];
        yield '510 avec TJM' => [PeriodeSalaire::Journaliere, 510.0, 'Taux journalier (TJM): 510'];
        yield '510 avec tarif journalier' => [PeriodeSalaire::Journaliere, 510.0, 'Tarif journalier'];
        yield '510 en freelance' => [PeriodeSalaire::Journaliere, 510.0, 'Développeur PHP - Freelance'];
        yield '510 €/jour' => [PeriodeSalaire::Journaliere, 510.0, '510 €/jour'];
        yield '510 euros par jour' => [PeriodeSalaire::Journaliere, 510.0, '510 euros par jour'];
        yield '510 avec « travail de jour » reste inconnu' => [PeriodeSalaire::Inconnue, 510.0, 'travail de jour'];
        yield '100 avec TJM' => [PeriodeSalaire::Journaliere, 100.0, 'Taux journalier (TJM): 100'];
        yield '99 est inconnu' => [PeriodeSalaire::Inconnue, 99.0];
        yield '45 est inconnu' => [PeriodeSalaire::Inconnue, 45.0];
        yield '31 est inconnu' => [PeriodeSalaire::Inconnue, 31.0];
        yield '30 est horaire' => [PeriodeSalaire::Horaire, 30.0];
        yield '10 est horaire' => [PeriodeSalaire::Horaire, 10.0];
        yield '9 est inconnu' => [PeriodeSalaire::Inconnue, 9.0];
        yield '0 est inconnu' => [PeriodeSalaire::Inconnue, 0.0];
        yield '52 000 avec TJM reste annuel' => [PeriodeSalaire::Annuelle, 52000.0, 'Taux journalier (TJM): 52000'];
    }

    #[DataProvider('montants')]
    public function testDevineLaPeriode(PeriodeSalaire $attendu, float $montant, string $annonce = ''): void
    {
        self::assertSame($attendu, PeriodeSalaire::deviner($montant, $annonce));
    }

    /** @return iterable<string, array{PeriodeSalaire, ?string}> */
    public static function codes(): iterable
    {
        yield 'annuelle' => [PeriodeSalaire::Annuelle, null];
        yield 'mensuelle' => [PeriodeSalaire::Mensuelle, 'monthly'];
        yield 'journalière' => [PeriodeSalaire::Journaliere, 'daily'];
        yield 'horaire' => [PeriodeSalaire::Horaire, 'hourly'];
        yield 'inconnue' => [PeriodeSalaire::Inconnue, null];
    }

    #[DataProvider('codes')]
    public function testCodeDeLaPeriode(PeriodeSalaire $periode, ?string $attendu): void
    {
        self::assertSame($attendu, $periode->code());
    }
}
