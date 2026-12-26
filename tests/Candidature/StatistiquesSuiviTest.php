<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\SelectionSuivi;
use App\Candidature\StatistiquesSuivi;
use App\Candidature\StatutCandidature as S;
use App\Tests\Support\Candidatures;
use PHPUnit\Framework\TestCase;

final class StatistiquesSuiviTest extends TestCase
{
    private \DateTimeImmutable $maintenant;

    protected function setUp(): void
    {
        $this->maintenant = new \DateTimeImmutable('2026-12-24 10:00:00');
    }

    /** @return list<\App\Candidature\Candidature> */
    private function exemple(): array
    {
        return [
            Candidatures::creer(S::EntretienRh, '2026-12-12', null, '2026-12-29 14:00', 'Acme'),
            Candidatures::creer(S::Envoyee, '2026-12-20', '2026-12-27', null, 'Globex'),
            Candidatures::creer(S::SansReponse, '2026-12-10', '2026-12-25', null, 'Soylent'),
            Candidatures::creer(S::Contactee, '2026-12-22', '2027-01-05', null, 'Initech'),
            Candidatures::creer(S::AEnvoyer, null, null, null, 'Umbrella'),
            Candidatures::creer(S::Refusee, '2026-12-01', null, null, 'Hooli'),
        ];
    }

    public function testLesChiffresEtLesTauxSuiventLesDefinitionsDecidees(): void
    {
        $chiffres = StatistiquesSuivi::calculer($this->exemple(), $this->maintenant);

        self::assertSame(6, $chiffres->total);
        self::assertSame(3, $chiffres->actives, 'Tout sauf Refusée, Sans réponse et À envoyer.');
        self::assertSame(1, $chiffres->entretiens);
        self::assertSame(0, $chiffres->offresRecues);
        self::assertSame(1, $chiffres->refus);
        self::assertSame(2, $chiffres->relancesDues, 'Envoyée (dimanche) et Sans réponse (jeudi 25) ; Contactée est en janvier.');
        self::assertSame(5, $chiffres->envoyees, 'Tout statut sauf À envoyer.');
        self::assertSame(60, $chiffres->tauxReponse(), 'Contactée, entretien et Refusée : 3 sur 5.');
        self::assertSame(20, $chiffres->tauxEntretien(), '1 entretien sur 5 envoyées.');
        self::assertSame(1, $chiffres->parStatut['Entretien RH']);
        self::assertSame(0, $chiffres->parStatut['Offre reçue']);
    }

    public function testUneDateDEntretienCompteMemeSiLeStatutAAvance(): void
    {
        $chiffres = StatistiquesSuivi::calculer([
            Candidatures::creer(S::Refusee, '2026-12-01', null, '2026-12-10 10:00'),
            Candidatures::creer(S::OffreRecue, '2026-12-02'),
            Candidatures::creer(S::Refusee, '2026-12-03'),
        ], $this->maintenant);

        self::assertSame(2, $chiffres->entretiensAtteints);
        self::assertSame(67, $chiffres->tauxEntretien());
    }

    public function testSansCandidatureEnvoyeeLesTauxSontVidesSansDivisionParZero(): void
    {
        foreach ([[], [Candidatures::creer(S::AEnvoyer)]] as $candidatures) {
            $chiffres = StatistiquesSuivi::calculer($candidatures, $this->maintenant);

            self::assertSame(0, $chiffres->envoyees);
            self::assertNull($chiffres->tauxReponse());
            self::assertNull($chiffres->tauxEntretien());
        }
        self::assertTrue(StatistiquesSuivi::calculer([], $this->maintenant)->vide());
        self::assertFalse(StatistiquesSuivi::calculer([Candidatures::creer(S::AEnvoyer)], $this->maintenant)->vide());
    }

    public function testLesEnvoisParSemaineSurHuitSemainesEtLeurResume(): void
    {
        $chiffres = StatistiquesSuivi::calculer([
            Candidatures::creer(S::Envoyee, '2026-12-22'),
            Candidatures::creer(S::Contactee, '2026-12-15'),
            Candidatures::creer(S::Refusee, '2026-12-16'),
            Candidatures::creer(S::Envoyee, '2026-01-05'),
            Candidatures::creer(S::AEnvoyer, '2026-12-22'),
        ], $this->maintenant);

        self::assertCount(StatistiquesSuivi::SEMAINES, $chiffres->envoyeesParSemaine);
        self::assertSame('02/11', array_key_first($chiffres->envoyeesParSemaine));
        self::assertSame(1, $chiffres->envoyeesParSemaine['21/12']);
        self::assertSame(2, $chiffres->envoyeesParSemaine['14/12']);
        self::assertSame(3, array_sum($chiffres->envoyeesParSemaine), 'Hors fenêtre et « À envoyer » écartés.');
        self::assertStringContainsString('3 candidatures envoyées', $chiffres->resumeSemaines());
        self::assertStringContainsString('semaine du 14/12 (2)', $chiffres->resumeSemaines());
    }

    public function testLesFiltresDuTableauDeBordRetrouventLesMemesCandidatures(): void
    {
        $toutes = $this->exemple();
        $noms = static fn (array $liste): array => array_map(static fn ($c): string => $c->getEntreprise(), $liste);

        self::assertSame(['Acme', 'Globex', 'Initech'], $noms(SelectionSuivi::appliquer($toutes, null, SelectionSuivi::ACTIVES, $this->maintenant)));
        self::assertSame(['Acme'], $noms(SelectionSuivi::appliquer($toutes, null, SelectionSuivi::ENTRETIENS, $this->maintenant)));
        self::assertSame(['Globex', 'Soylent'], $noms(SelectionSuivi::appliquer($toutes, null, SelectionSuivi::RELANCES, $this->maintenant)));
        self::assertSame(['Hooli'], $noms(SelectionSuivi::appliquer($toutes, S::Refusee, null, $this->maintenant)));
        self::assertNull(SelectionSuivi::filtreValide('n\'importe quoi'));
    }
}
