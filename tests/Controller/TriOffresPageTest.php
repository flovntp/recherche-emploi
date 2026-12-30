<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\OffreRepository;
use App\Recherche\Recherche;
use App\Recherche\RechercheOffre;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Page /offres : le sélecteur de tri et l'ordre des cartes. Trois offres dont les trois ordres diffèrent :
 *  - ajout (vue le plus récemment d'abord) : Globex, Initech, Acme ;
 *  - annonce (la plus récente d'abord)     : Acme, Globex, Initech ;
 *  - salaire (le plus haut d'abord)        : Initech, Acme, Globex (sans salaire en dernier).
 */
final class TriOffresPageTest extends NavigateurTestCase
{
    /** @var array<string, int> identifiant de l'offre, par entreprise */
    private array $ids = [];
    private int $rechercheId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->enregistrer('Acme', '2026-12-24 08:00:00', '2026-12-23 08:00:00', 60000, 70000);
        $this->enregistrer('Initech', '2026-12-24 10:00:00', '2026-12-10 08:00:00', 90000, 100000);
        $this->enregistrer('Globex', '2026-12-24 12:00:00', '2026-12-15 08:00:00', null, null);
        $this->lierARecherche();
    }

    private function enregistrer(string $entreprise, string $vueLe, string $publieeLe, ?int $min, ?int $max): void
    {
        $brute = new OffreBrute(
            source: 'jobicy',
            idExterne: $entreprise,
            intitule: 'Développeur PHP '.$entreprise,
            entreprise: $entreprise,
            remote: true,
            publieeLe: new \DateTimeImmutable($publieeLe),
            salaireMin: $min,
            salaireMax: $max,
            salaireDevise: null === $min ? null : 'EUR',
        );
        $offre = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable($vueLe))->offres[0];
        $this->ids[$entreprise] = (int) $offre->getId();
    }

    private function lierARecherche(): void
    {
        $recherche = new Recherche();
        $recherche->setIntitules(['Développeur PHP']);
        $this->em()->persist($recherche);
        foreach ($this->ids as $id) {
            $this->em()->persist(new RechercheOffre($recherche, $this->em()->find(Offre::class, $id), new \DateTimeImmutable('2026-12-24 13:00:00')));
        }
        $this->em()->flush();
        $this->rechercheId = (int) $recherche->getId();
    }

    /** @return list<string> les entreprises des cartes, dans l'ordre affiché */
    private function ordre(Crawler $page): array
    {
        $parId = array_flip($this->ids);

        return $page->filter('article.offre')->each(static fn (Crawler $a): string => $parId[(int) substr((string) $a->attr('id'), \strlen('offre-'))]);
    }

    public function testLeSelecteurDeTriEstHorsDuPanneauReplieEtRattacheAuFormulaire(): void
    {
        $page = $this->client->request('GET', '/offres');

        self::assertResponseIsSuccessful();
        $select = $page->filter('select[name="tri"]');
        self::assertCount(1, $select);
        self::assertSame('formulaire-offres', $select->attr('form'));
        self::assertCount(1, $page->filter('form#formulaire-offres'));
        self::assertCount(1, $page->filter('.filtres-tete select[name="tri"]'));
        self::assertCount(0, $page->filter('#filtres-offres select[name="tri"]'));
    }

    public function testLeSelecteurProposeLesTroisTrisEtChoisitLAjoutParDefaut(): void
    {
        $page = $this->client->request('GET', '/offres');

        $options = $page->filter('select[name="tri"] option');
        self::assertSame(['ajout', 'annonce', 'salaire'], $options->each(static fn (Crawler $o): ?string => $o->attr('value')));
        self::assertSame(
            ['Date d\'ajout', 'Date de l\'annonce', 'Salaire'],
            $options->each(static fn (Crawler $o): string => trim($o->text())),
        );
        self::assertSame(['ajout'], $page->filter('select[name="tri"] option[selected]')->each(static fn (Crawler $o): ?string => $o->attr('value')));
    }

    public function testParDefautLesOffresSontParDateDAjout(): void
    {
        self::assertSame(['Globex', 'Initech', 'Acme'], $this->ordre($this->client->request('GET', '/offres')));
    }

    public function testLeTriParSalaireMetLesPlusHautsEnPremierEtLesSansSalaireALaFin(): void
    {
        $page = $this->client->request('GET', '/offres?tri=salaire');

        self::assertResponseIsSuccessful();
        self::assertSame(['Initech', 'Acme', 'Globex'], $this->ordre($page));
        self::assertSame(['salaire'], $page->filter('select[name="tri"] option[selected]')->each(static fn (Crawler $o): ?string => $o->attr('value')));
    }

    public function testUnSalaireEcritSeulementEnTexteResteEnTeteAuDelaDeLaLimite(): void
    {
        $brute = static fn (string $id, ?string $texte, ?int $montant): OffreBrute => new OffreBrute(
            source: 'jobicy',
            idExterne: $id,
            intitule: 'Développeur '.$id,
            entreprise: $id,
            remote: true,
            salaireTexte: $texte,
            salaireMin: $montant,
            salaireMax: $montant,
            salaireDevise: null === $montant ? null : 'EUR',
        );
        $lot = array_map(static fn (int $i): OffreBrute => $brute('Umbrella '.$i, null, 50000), range(1, OffreRepository::LIMITE));
        $enregistreur = static::getContainer()->get(EnregistreurOffres::class);
        $enregistreur->enregistrerLot($lot, new \DateTimeImmutable('2026-12-24 14:00:00'));
        // Vue avant toutes les autres et sans montant enregistré : elle manquerait si la base coupait la liste avant le tri.
        $hooli = $enregistreur->enregistrerLot([$brute('Hooli', '190 000 € par an', null)], new \DateTimeImmutable('2026-12-20 08:00:00'))->offres[0];

        $cartes = $this->client->request('GET', '/offres?tri=salaire')->filter('article.offre');

        self::assertCount(OffreRepository::LIMITE, $cartes);
        self::assertSame('offre-'.$hooli->getId(), $cartes->first()->attr('id'));
    }

    public function testLeTriParDateDeLAnnonceMetLaPlusRecenteEnPremier(): void
    {
        $page = $this->client->request('GET', '/offres?tri=annonce');

        self::assertResponseIsSuccessful();
        self::assertSame(['Acme', 'Globex', 'Initech'], $this->ordre($page));
        self::assertSame(['annonce'], $page->filter('select[name="tri"] option[selected]')->each(static fn (Crawler $o): ?string => $o->attr('value')));
    }

    public function testLeTriSAppliqueAussiAUneRechercheEtLaRechercheResteDansLeFormulaire(): void
    {
        $page = $this->client->request('GET', '/offres?recherche='.$this->rechercheId.'&tri=salaire');

        self::assertResponseIsSuccessful();
        self::assertSame(['Initech', 'Acme', 'Globex'], $this->ordre($page));
        $cache = $page->filter('form#formulaire-offres input[type="hidden"][name="recherche"]');
        self::assertCount(1, $cache);
        self::assertSame((string) $this->rechercheId, $cache->attr('value'));
        self::assertSame(['Acme', 'Globex', 'Initech'], $this->ordre($this->client->request('GET', '/offres?recherche='.$this->rechercheId.'&tri=annonce')));
    }

    public function testUneAncienneAdresseSansTriResteParDateDAjout(): void
    {
        $page = $this->client->request('GET', '/offres?texte=php&masquerExpirees=1');

        self::assertResponseIsSuccessful();
        self::assertSame(['Globex', 'Initech', 'Acme'], $this->ordre($page));
    }

    public function testUneValeurDeTriInconnueNeDonnePasD500(): void
    {
        $this->client->request('GET', '/offres?tri=n-importe-quoi');

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public function testLeTriNApparaitQuUneFoisEtNeChangePasLaPastilleDesFiltres(): void
    {
        $page = $this->client->request('GET', '/offres?tri=salaire');

        self::assertCount(1, $page->filter('[name="tri"]'));
        self::assertCount(0, $page->filter('.filtres-nombre'));
    }

    public function testUnFiltreAjouteGardeSaPastilleAvecLeTri(): void
    {
        $page = $this->client->request('GET', '/offres?tri=salaire&texte=php');

        self::assertStringStartsWith('1', trim($page->filter('.filtres-nombre')->text()));
    }
}
