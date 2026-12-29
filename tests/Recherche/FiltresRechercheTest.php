<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Recherche\FiltresRecherche;
use App\Recherche\Recherche;
use App\Tests\Support\ConvertisseurFixe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Filtres de salaire et de concordance d'une recherche : service pur, aucune base. */
final class FiltresRechercheTest extends TestCase
{
    private function filtres(?ConvertisseurFixe $convertisseur = null): FiltresRecherche
    {
        return new FiltresRecherche($convertisseur ?? new ConvertisseurFixe(['CAD' => 1.6]));
    }

    private function offre(?int $min = null, ?int $max = null, ?string $devise = null): Offre
    {
        $offre = new Offre('empreinte-fictive', 'Développeur PHP', new \DateTimeImmutable('2026-12-24 08:00:00'));
        $offre->completerAvec(new OffreBrute(source: 'adzuna', idExterne: '1', intitule: 'Développeur PHP', salaireMin: $min, salaireMax: $max, salaireDevise: $devise));

        return $offre;
    }

    private function recherche(?int $min, ?int $max, bool $inclureSansSalaire = true): Recherche
    {
        $recherche = new Recherche();
        $recherche->setSalaireMin($min);
        $recherche->setSalaireMax($max);
        $recherche->setInclureSansSalaire($inclureSansSalaire);

        return $recherche;
    }

    public function testSansFiltreDeSalaireToutPasseMemeSansSalaire(): void
    {
        self::assertTrue($this->filtres()->passeLeSalaire($this->recherche(null, null, false), $this->offre()));
    }

    public function testOffreSansSalairePasseSeulementSiLaRechercheLAccepte(): void
    {
        $filtres = $this->filtres();

        self::assertTrue($filtres->passeLeSalaire($this->recherche(40000, 60000, true), $this->offre()));
        self::assertFalse($filtres->passeLeSalaire($this->recherche(40000, 60000, false), $this->offre()));
    }

    public function testUnSalaireEnTexteLibreEstFiltreCommeLesAutres(): void
    {
        $offre = new Offre('empreinte-fictive', 'Développeur PHP', new \DateTimeImmutable('2026-12-24 08:00:00'));
        $offre->completerAvec(new OffreBrute(source: 'remotive', idExterne: '1', intitule: 'Développeur PHP', salaireTexte: 'CA$32k - CA$48k'));

        self::assertTrue($this->filtres()->passeLeSalaire($this->recherche(30000, null, false), $offre)); // 20 000 – 30 000 €
        self::assertFalse($this->filtres()->passeLeSalaire($this->recherche(31000, null), $offre));
    }

    /** @return iterable<string, array{?int, ?int, ?int, ?int, bool}> recherche min, max, offre min, max, attendu */
    public static function fourchettes(): iterable
    {
        yield 'dedans' => [40000, 60000, 45000, 55000, true];
        yield 'chevauche par le bas' => [40000, 60000, 35000, 42000, true];
        yield 'chevauche par le haut' => [40000, 60000, 58000, 70000, true];
        yield 'englobe la recherche' => [40000, 60000, 30000, 80000, true];
        yield 'touche la borne basse' => [40000, 60000, 30000, 40000, true];
        yield 'entièrement en dessous' => [40000, 60000, 30000, 39999, false];
        yield 'entièrement au dessus' => [40000, 60000, 60001, 70000, false];
        yield 'minimum seul, offre au dessus' => [40000, null, 50000, 52000, true];
        yield 'minimum seul, offre en dessous' => [40000, null, 30000, 35000, false];
        yield 'maximum seul, offre au dessus' => [null, 60000, 65000, 70000, false];
        yield 'maximum seul, offre en dessous' => [null, 60000, 30000, 35000, true];
        yield 'offre avec un seul montant, dedans' => [40000, 60000, 50000, null, true];
        yield 'offre avec un seul montant, dehors' => [40000, 60000, null, 30000, false];
    }

    #[DataProvider('fourchettes')]
    public function testFourchetteQuiChevauche(?int $min, ?int $max, ?int $offreMin, ?int $offreMax, bool $attendu): void
    {
        self::assertSame($attendu, $this->filtres()->passeLeSalaire($this->recherche($min, $max, false), $this->offre($offreMin, $offreMax)));
    }

    public function testUnTarifJournalierEstFiltreEnSalaireAnnuel(): void
    {
        $freelance = new Offre('empreinte-fictive', 'Développeur PHP', new \DateTimeImmutable('2026-12-24 08:00:00'));
        $freelance->completerAvec(new OffreBrute(source: 'adzuna', idExterne: '1', intitule: 'Développeur PHP', description: 'Taux journalier (TJM): 510', salaireTexte: '510 € brut/an', salaireMin: 510, salaireMax: 510, salaireDevise: 'EUR'));
        $mensuelle = new Offre('empreinte-fictive-2', 'Développeur PHP', new \DateTimeImmutable('2026-12-24 08:00:00'));
        $mensuelle->completerAvec(new OffreBrute(source: 'adzuna', idExterne: '2', intitule: 'Développeur PHP', salaireTexte: '2 900 € brut/an', salaireMin: 2900, salaireMax: 2900, salaireDevise: 'EUR'));
        $recherche = $this->recherche(45000, null, false);

        self::assertTrue($this->filtres()->passeLeSalaire($recherche, $freelance), '510 € par jour font environ 111 000 € par an');
        self::assertFalse($this->filtres()->passeLeSalaire($recherche, $mensuelle), '2 900 € par mois font 34 800 € par an');
    }

    public function testUnScoreNulNEcarteJamaisUneOffre(): void
    {
        $recherche = new Recherche();
        $recherche->setSeuilConcordance(70);
        $recherche->setMasquerSousSeuil(true);

        self::assertFalse($this->filtres()->masqueeSousLeSeuil($recherche, null));
        self::assertTrue($this->filtres()->passe($recherche, $this->offre(), null));
    }

    public function testScoreSousLeSeuilMasquerSeulementSiDemande(): void
    {
        $filtres = $this->filtres();
        $recherche = new Recherche();
        $recherche->setSeuilConcordance(70);

        self::assertFalse($filtres->masqueeSousLeSeuil($recherche, 40), 'masquerSousSeuil est faux : rien n\'est masqué');
        $recherche->setMasquerSousSeuil(true);
        self::assertTrue($filtres->masqueeSousLeSeuil($recherche, 69));
        self::assertFalse($filtres->masqueeSousLeSeuil($recherche, 70), 'le seuil lui-même passe');
        self::assertFalse($filtres->passe($recherche, $this->offre(), 10));
        self::assertTrue($filtres->passe($recherche, $this->offre(), 90));
    }

    public function testSansSeuilRienNEstMasque(): void
    {
        $recherche = new Recherche();
        $recherche->setMasquerSousSeuil(true);

        self::assertFalse($this->filtres()->masqueeSousLeSeuil($recherche, 5));
    }

    public function testUnSalaireEnDeviseEstCompareEnEuros(): void
    {
        // 75 000 – 95 000 CAD au taux fictif de 1,60 : 46 875 – 59 375 €.
        $offre = $this->offre(75000, 95000, 'CAD');

        self::assertFalse($this->filtres()->passeLeSalaire($this->recherche(60000, null), $offre));
        self::assertTrue($this->filtres()->passeLeSalaire($this->recherche(45000, null), $offre));
        self::assertFalse($this->filtres()->passeLeSalaire($this->recherche(null, 45000), $offre));
    }

    public function testDeviseInconnueCompteeEnEurosEtTauxIndisponibleLaissePasser(): void
    {
        $recherche = $this->recherche(60000, null);

        self::assertTrue($this->filtres()->passeLeSalaire($recherche, $this->offre(75000, 95000)));
        self::assertFalse($this->filtres()->passeLeSalaire($recherche, $this->offre(30000, 40000)));
        self::assertTrue($this->filtres()->passeLeSalaire($recherche, $this->offre(30000, 40000, 'XYZ')));
    }

    public function testAucunTauxDemandeSansFiltreNiDeviseEtrangere(): void
    {
        $convertisseur = new ConvertisseurFixe();

        $this->filtres($convertisseur)->passeLeSalaire($this->recherche(null, null), $this->offre(75000, 95000, 'CAD'));
        $this->filtres($convertisseur)->passeLeSalaire($this->recherche(60000, null), $this->offre(75000, 95000, 'EUR'));

        self::assertSame(0, $convertisseur->demandes);
    }
}
