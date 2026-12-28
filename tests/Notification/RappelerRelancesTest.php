<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Candidature\CandidatureRepository;
use App\Candidature\StatutCandidature;
use App\Notification\AbonnementPush;
use App\Notification\AbonnementPushRepository;
use App\Notification\EnvoiNotifications;
use App\Notification\MessagePush;
use App\Notification\RappelerRelances;
use App\Notification\RappelerRelancesHandler;
use App\Reglages\StockReglages;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Candidatures;
use App\Tests\Support\PasserelleFactice;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Rappel du matin des relances : passerelle simulée, candidatures fictives, horloge figée (heure de Paris). */
final class RappelerRelancesTest extends BaseDeDonneesTestCase
{
    private const MATIN = '2026-12-28 09:00:00';
    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/appareil-1';

    private PasserelleFactice $passerelle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->passerelle = new PasserelleFactice();
    }

    private function abonner(): void
    {
        $this->em->persist(new AbonnementPush(self::ENDPOINT, 'BPcleFictive', 'authFictive', new \DateTimeImmutable('2026-12-27')));
        $this->em->flush();
    }

    private function candidature(string $relance, StatutCandidature $statut = StatutCandidature::Envoyee, string $entreprise = 'Acme'): void
    {
        $this->em->persist(Candidatures::creer($statut, relance: $relance, entreprise: $entreprise));
        $this->em->flush();
    }

    private function passer(string $heureDeParis = self::MATIN): void
    {
        $horloge = new MockClock($heureDeParis, 'Europe/Paris');
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/suivi');
        $abonnements = new AbonnementPushRepository(self::getContainer()->get('doctrine'));
        $handler = new RappelerRelancesHandler(
            new StockReglages($this->em),
            new CandidatureRepository(self::getContainer()->get('doctrine')),
            new EnvoiNotifications($abonnements, $this->passerelle, $this->em, $horloge, new NullLogger()),
            $urls,
            $horloge,
            new NullLogger(),
        );
        $handler(new RappelerRelances());
    }

    private function dernierRappel(): ?string
    {
        return (new StockReglages($this->em))->charger()->getDernierRappelRelances()?->format('Y-m-d');
    }

    /** @return list<string> */
    private function titres(): array
    {
        return array_map(static fn (MessagePush $m): string => $m->titre, $this->passerelle->messages);
    }

    public function testUneRelanceDuJourEstAnnonceeUneSeuleFois(): void
    {
        $this->abonner();
        $this->candidature('2026-12-28');
        $this->candidature('2026-12-27', entreprise: 'Ancienne');
        $this->candidature('2026-12-29', entreprise: 'Demain');

        $this->passer();
        $this->passer('2026-12-28 11:00:00');

        self::assertSame(['1 relance à faire'], $this->titres(), 'au premier passage : seulement celles du jour');
        self::assertSame('Acme — Architecte IA', $this->passerelle->messages[0]->corps);
        self::assertSame('/suivi', $this->passerelle->messages[0]->url);
        self::assertSame('2026-12-28', $this->dernierRappel());
    }

    public function testLesRelancesDepuisLeDernierRappelSontGroupees(): void
    {
        $this->abonner();
        $this->passer('2026-12-24 09:00:00');
        foreach (['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-28'] as $i => $date) {
            $this->candidature($date, entreprise: 'Entreprise '.$i);
        }

        $this->passer();

        self::assertSame(['4 relances à faire'], $this->titres(), 'celle du 24, déjà couverte, ne revient pas');
        self::assertSame("Entreprise 1 — Architecte IA\nEntreprise 2 — Architecte IA\nEntreprise 3 — Architecte IA\n… et 1 de plus", $this->passerelle->messages[0]->corps);
    }

    public function testRienAvantNeufHeuresNiApresVingtHeures(): void
    {
        $this->abonner();
        $this->candidature('2026-12-28');

        $this->passer('2026-12-28 08:59:00');
        $this->passer('2026-12-28 20:00:00');

        self::assertSame([], $this->titres());
        self::assertNull($this->dernierRappel());
    }

    public function testLeReglageDecocheArreteLeRappel(): void
    {
        $this->abonner();
        $this->candidature('2026-12-28');
        $stock = new StockReglages($this->em);
        $stock->charger()->setRappelRelances(false);
        $stock->enregistrer();

        $this->passer();

        self::assertSame([], $this->titres());
        self::assertNull($this->dernierRappel());
    }

    public function testSansAbonneLeRappelNEstPasNote(): void
    {
        $this->candidature('2026-12-28');

        $this->passer();

        self::assertNull($this->dernierRappel());
    }

    public function testUnEnvoiEnEchecEstRetente(): void
    {
        $this->abonner();
        $this->candidature('2026-12-28');
        $this->passerelle = new PasserelleFactice([self::ENDPOINT => 'echec']);
        $this->passer();
        self::assertNull($this->dernierRappel());

        $this->passerelle = new PasserelleFactice();
        $this->passer('2026-12-28 09:10:00');

        self::assertSame(['1 relance à faire'], $this->titres());
        self::assertSame('2026-12-28', $this->dernierRappel());
    }

    public function testLesStatutsNonRelancablesSontIgnoresEtLeJourEstNote(): void
    {
        $this->abonner();
        foreach ([StatutCandidature::Refusee, StatutCandidature::OffreRecue, StatutCandidature::AEnvoyer] as $statut) {
            $this->candidature('2026-12-28', $statut);
        }

        $this->passer();

        self::assertSame([], $this->titres());
        self::assertSame('2026-12-28', $this->dernierRappel(), 'rien à annoncer');
    }
}
