<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\EnregistreurOffres;
use App\Offre\OffreBrute;
use App\Tests\Support\NavigateurTestCase;

/** Première cellule de la liste du suivi : entreprise, intitulé, puis contrat · temps · tarif. */
final class ListeSuiviTest extends NavigateurTestCase
{
    public function testLaPremiereCelluleReunitEntrepriseIntituleEtConditions(): void
    {
        $brute = new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', contrat: 'Freelance', salaireTexte: '510 €/jour', texteComplet: 'Mission à temps plein.');
        $offre = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-29 09:00:00'))->offres[0];
        $this->candidature($offre);

        $cellule = $this->client->request('GET', '/suivi')->filter('tbody td')->first();

        self::assertResponseIsSuccessful();
        self::assertSame('Acme', $cellule->filter('a.lien-ligne')->text());
        self::assertSame('Développeur PHP', $cellule->filter('.intitule-suivi')->text());
        self::assertSame('Freelance · Temps plein · 510 €/j', str_replace("\u{A0}", ' ', $cellule->filter('.conditions-suivi')->text()));
    }

    public function testSansConditionsConnuesLaLigneNEstPasAffichee(): void
    {
        $this->candidature(null);

        $page = $this->client->request('GET', '/suivi');

        self::assertCount(1, $page->filter('.intitule-suivi'));
        self::assertCount(0, $page->filter('.conditions-suivi'));
    }
}
