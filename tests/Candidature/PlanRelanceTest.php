<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\PlanRelance;
use App\Candidature\StatutCandidature;
use App\Tests\Support\Candidatures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlanRelanceTest extends TestCase
{
    private static function date(?string $jour): ?\DateTimeImmutable
    {
        return null === $jour ? null : new \DateTimeImmutable($jour);
    }

    /** @return iterable<string, array{StatutCandidature, ?string, ?string, int, ?string}> */
    public static function cas(): iterable
    {
        yield 'envoyée : envoi + délai par défaut' => [StatutCandidature::Envoyee, '2026-12-20', null, 7, '2026-12-27'];
        yield 'envoyée : délai réglé' => [StatutCandidature::Envoyee, '2026-12-20', null, 10, '2026-12-30'];
        yield 'envoyée sans date d\'envoi : pas de relance' => [StatutCandidature::Envoyee, null, null, 7, null];
        yield 'une relance déjà prévue est gardée' => [StatutCandidature::Envoyee, '2026-12-20', '2026-12-23', 7, '2026-12-23'];
        yield 'à envoyer : jamais' => [StatutCandidature::AEnvoyer, '2026-12-20', '2026-12-23', 7, null];
        yield 'refusée : jamais' => [StatutCandidature::Refusee, '2026-12-20', '2026-12-23', 7, null];
        yield 'offre reçue : jamais' => [StatutCandidature::OffreRecue, '2026-12-20', null, 7, null];
        yield 'contactée sans relance prévue : pas de calcul automatique' => [StatutCandidature::Contactee, '2026-12-20', null, 7, null];
        yield 'contactée avec relance prévue : gardée' => [StatutCandidature::Contactee, '2026-12-20', '2027-01-05', 7, '2027-01-05'];
    }

    #[DataProvider('cas')]
    public function testLaRelancePrevue(StatutCandidature $statut, ?string $envoi, ?string $prevue, int $delai, ?string $attendu): void
    {
        $relance = PlanRelance::resoudre($statut, self::date($envoi), self::date($prevue), $delai);

        self::assertSame($attendu, $relance?->format('Y-m-d'));
    }

    public function testUneRelanceDeCetteSemaineOuEnRetardEstDue(): void
    {
        $jeudi = new \DateTimeImmutable('2026-12-24 10:00:00');

        self::assertTrue(Candidatures::creer(StatutCandidature::Envoyee, '2026-12-20', '2026-12-27')->relanceDue($jeudi), 'Dimanche : encore cette semaine.');
        self::assertTrue(Candidatures::creer(StatutCandidature::SansReponse, '2026-12-10', '2026-12-17')->relanceDue($jeudi), 'En retard.');
        self::assertFalse(Candidatures::creer(StatutCandidature::Envoyee, '2026-12-21', '2026-12-28')->relanceDue($jeudi), 'Lundi prochain.');
        self::assertFalse(Candidatures::creer(StatutCandidature::Refusee, '2026-12-10', '2026-12-17')->relanceDue($jeudi), 'Refusée : pas de relance.');
    }
}
