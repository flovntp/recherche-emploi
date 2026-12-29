<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Configuration\CoffreSecrets;
use App\Offre\ErreurSource;
use App\Offre\Quota\BudgetAdzuna;
use App\Offre\Source\Adzuna;
use App\Recherche\CritereRecherche;
use App\Recherche\RechercheRepository;
use App\Tests\Support\Montage;
use App\Tests\Support\QuotaMemoire;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AdzunaTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];
    private ?MockClock $horloge = null;
    private ?QuotaMemoire $compteur = null;
    private ?ArrayAdapter $cache = null;

    /** @param int $plafond appels autorisés par mois ; compteur, horloge et cache sont gardés d'une source à l'autre dans le test */
    private function source(MockResponse $reponse, ?string $cle = 'cle-secrete', int $plafond = 25): Adzuna
    {
        $client = new MockHttpClient(function (string $methode, string $url) use ($reponse): MockResponse {
            $this->urls[] = $url;

            return $reponse;
        }, 'https://api.adzuna.com');

        return $this->construire($client, $cle, $plafond);
    }

    private function construire(MockHttpClient $client, ?string $cle, int $plafond): Adzuna
    {
        $this->horloge ??= new MockClock('2026-12-24 10:00:00');
        $this->compteur ??= new QuotaMemoire($this->createStub(EntityManagerInterface::class), $this->horloge);
        $budget = new BudgetAdzuna($this->compteur, $this->createStub(RechercheRepository::class), $this->horloge, $plafond);

        return new Adzuna($client, Montage::coffre([CoffreSecrets::ADZUNA_APP_ID => 'id-fictif', CoffreSecrets::ADZUNA_APP_KEY => $cle]), 'fr', $budget, $this->cache ??= new ArrayAdapter());
    }

    /** Source dont chaque appel reçoit une réponse neuve (plusieurs appels dans un même test). */
    private function sourceNeuve(int $statut = 200, int $plafond = 25): Adzuna
    {
        $corps = (string) file_get_contents(__DIR__.'/../Fixtures/adzuna/recherche.json');
        $client = new MockHttpClient(function (string $methode, string $url) use ($corps, $statut): MockResponse {
            $this->urls[] = $url;

            return new MockResponse($corps, ['http_code' => $statut, 'response_headers' => ['content-type' => 'application/json']]);
        }, 'https://api.adzuna.com');

        return $this->construire($client, 'cle-secrete', $plafond);
    }

    private function fixture(): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../Fixtures/adzuna/recherche.json'), ['response_headers' => ['content-type' => 'application/json']]);
    }

    public function testMappeLesOffresEnZone(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Développeur PHP', false, 'Exempleville', 30));

        self::assertCount(2, $offres, 'l\'annonce sans identifiant est ignorée');
        $php = $offres[0];
        self::assertSame('adzuna', $php->source);
        self::assertSame('4001', $php->idExterne);
        self::assertSame('Développeur PHP Senior (H/F)', $php->intitule);
        self::assertSame('Acme', $php->entreprise);
        self::assertSame('Exempleville (75)', $php->lieu);
        self::assertFalse($php->remote);
        self::assertSame('CDI', $php->contrat);
        self::assertSame(52000, $php->salaireMin);
        self::assertSame('EUR', $php->salaireDevise);
        self::assertSame(60000, $php->salaireMax);
        self::assertSame("52\u{202F}000 – 60\u{202F}000 € brut/an", $php->salaireTexte);
        self::assertSame('2026-12-22', $php->publieeLe?->format('Y-m-d'));
        self::assertSame('https://www.adzuna.fr/details/4001', $php->url);
        self::assertStringNotContainsString('<b>', (string) $php->description);
    }

    public function testSalairePredictifIgnore(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Symfony', false, 'Exempleville', 30));

        self::assertSame('CDD', $offres[1]->contrat);
        self::assertNull($offres[1]->salaireMin);
        self::assertNull($offres[1]->salaireTexte);
    }

    public function testMontantsSansPeriodeSontAnnualisesSelonLAnnonce(): void
    {
        $annonces = [
            ['id' => '5001', 'title' => 'Développeur PHP freelance', 'description' => 'Acme. Taux journalier (TJM): 510', 'salary_min' => 510, 'salary_max' => 510, 'salary_is_predicted' => '0'],
            ['id' => '5002', 'title' => 'Développeur PHP', 'description' => 'Acme à Exempleville.', 'salary_min' => 2900, 'salary_max' => 2900, 'salary_is_predicted' => '0'],
            ['id' => '5003', 'title' => 'Développeur PHP', 'description' => 'Acme à Exempleville.', 'salary_min' => 600, 'salary_max' => 600, 'salary_is_predicted' => '0'],
        ];
        $reponse = new MockResponse((string) json_encode(['count' => 3, 'results' => $annonces]), ['response_headers' => ['content-type' => 'application/json']]);

        [$jour, $mois, $inconnue] = $this->source($reponse)->chercher(new CritereRecherche('PHP', false, 'Exempleville', 30));

        self::assertSame('510 €/jour', $jour->salaireTexte);
        self::assertSame([111180, 111180], [$jour->salaireMin, $jour->salaireMax]);
        self::assertSame("2\u{202F}900 € brut/mois", $mois->salaireTexte);
        self::assertSame([34800, 34800], [$mois->salaireMin, $mois->salaireMax]);
        self::assertSame('600 €', $inconnue->salaireTexte);
        self::assertNull($inconnue->salaireMin);
        self::assertNull($inconnue->salaireMax);
    }

    public function testRequeteEnZoneEtRemote(): void
    {
        $source = $this->source($this->fixture());
        $source->chercher(new CritereRecherche('Développeur PHP', false, 'Exempleville', 30));
        $source->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertStringContainsString('/v1/api/jobs/fr/search/1?', $this->urls[0]);
        self::assertStringContainsString('where=Exempleville', $this->urls[0]);
        self::assertStringContainsString('distance=30', $this->urls[0]);
        self::assertStringNotContainsString('what_or', $this->urls[0]);
        self::assertStringContainsString('what_or=', $this->urls[1]);
        self::assertStringNotContainsString('where=', $this->urls[1], 'le full remote n\'a pas de zone');
    }

    public function testRemoteMarqueLesOffres(): void
    {
        $offres = $this->source($this->fixture())->chercher(new CritereRecherche('Développeur PHP', true));

        self::assertTrue($offres[0]->remote);
        self::assertNull($offres[0]->lieu);
    }

    public function testResultatCompletQuandCountEstAtteint(): void
    {
        self::assertTrue($this->source($this->fixture())->rechercher(new CritereRecherche('PHP', true))->complet);
    }

    public function testResultatTronqueQuandCountDepasseLesResultatsRecus(): void
    {
        $reponse = new MockResponse('{"count":240,"results":[{"id":"1","title":"Poste A"},{"id":"2","title":"Poste B"}]}', ['response_headers' => ['content-type' => 'application/json']]);

        $resultat = $this->source($reponse)->rechercher(new CritereRecherche('PHP', true));

        self::assertCount(2, $resultat->offres);
        self::assertFalse($resultat->complet);
    }

    public function testNonConfigureeSansCle(): void
    {
        self::assertFalse($this->source($this->fixture(), null)->estConfiguree());
        self::assertFalse($this->source($this->fixture(), '')->estConfiguree());
        self::assertTrue($this->source($this->fixture())->estConfiguree());
    }

    public function testMemeCritereNonReinterrogeAvantLIntervalle(): void
    {
        $source = $this->sourceNeuve();
        $premier = $source->rechercher(new CritereRecherche('PHP', true));
        $second = $source->rechercher(new CritereRecherche('PHP', true));

        self::assertCount(1, $this->urls);
        self::assertTrue($premier->complet);
        self::assertEquals($premier->offres, $second->offres, 'les offres du dernier appel sont renvoyées');
        self::assertFalse($second->complet, 'entre deux appels le résultat n\'est pas complet : rien n\'expire');
    }

    public function testReinterrogeApresLIntervalle(): void
    {
        // Le 24 décembre à 10 h : 29 appels restants sur 7 j 14 h → un appel toutes les 6 h 14 environ (plancher de 4 h dépassé).
        $source = $this->sourceNeuve(200, 30);
        $source->rechercher(new CritereRecherche('PHP', true));
        $this->horloge?->sleep(4 * 3600);
        $source->rechercher(new CritereRecherche('PHP', true));
        self::assertCount(1, $this->urls, 'trop tôt : 4 h seulement');
        self::assertFalse($source->due(new CritereRecherche('PHP', true)));

        $this->horloge?->sleep(3 * 3600);
        self::assertTrue($source->due(new CritereRecherche('PHP', true)));
        $source->rechercher(new CritereRecherche('PHP', true));
        self::assertCount(2, $this->urls);
    }

    public function testCacheVideNeDepassePasLeQuota(): void
    {
        $this->sourceNeuve(200, 1)->rechercher(new CritereRecherche('PHP', true));
        $this->cache = new ArrayAdapter();

        $resultat = $this->sourceNeuve(200, 1)->rechercher(new CritereRecherche('Symfony', true));

        self::assertCount(1, $this->urls, 'le compteur en base fait foi, pas le cache');
        self::assertSame([], $resultat->offres);
        self::assertFalse($resultat->complet);
    }

    public function testQuotaAtteintLaisseLaSourceDeCoteSansErreur(): void
    {
        $source = $this->sourceNeuve(200, 2);
        foreach (['PHP', 'Symfony', 'Laravel'] as $intitule) {
            $resultat = $source->rechercher(new CritereRecherche($intitule, true));
        }

        self::assertCount(2, $this->urls);
        self::assertSame([], $resultat->offres);
        self::assertFalse($resultat->complet);
    }

    public function testReprendLeMoisSuivant(): void
    {
        $source = $this->sourceNeuve(200, 1);
        $source->rechercher(new CritereRecherche('PHP', true));
        $source->rechercher(new CritereRecherche('Symfony', true));
        self::assertCount(1, $this->urls);

        $this->horloge?->modify('2027-01-02 10:00:00');
        $source->rechercher(new CritereRecherche('Symfony', true));

        self::assertCount(2, $this->urls);
    }

    public function testReponse429VautQuotaAtteintPourLeMois(): void
    {
        $source = $this->sourceNeuve(429);

        $resultat = $source->rechercher(new CritereRecherche('PHP', true));
        $source->rechercher(new CritereRecherche('Symfony', true));

        self::assertSame([], $resultat->offres);
        self::assertFalse($resultat->complet);
        self::assertCount(1, $this->urls, 'après le 429, plus aucun appel ce mois-ci');
        self::assertStringContainsString('25 ce mois-ci', $source->libelleQuota());
    }

    public function testLeTestDeConnexionCompteDansLeQuota(): void
    {
        $source = $this->sourceNeuve(200, 1);

        self::assertSame('0 appel utilisé sur 1 ce mois-ci', $source->libelleQuota());
        $source->verifier();
        self::assertSame('1 appel utilisé sur 1 ce mois-ci', $source->libelleQuota());
        $this->expectException(ErreurSource::class);
        $this->expectExceptionMessage('quota mensuel');
        $source->verifier();
    }

    private function budget(int $quota, string $date, int $appelsFaits = 0): BudgetAdzuna
    {
        $horloge = new MockClock($date);
        $compteur = new QuotaMemoire($this->createStub(EntityManagerInterface::class), $horloge);
        for ($i = 0; $i < $appelsFaits; ++$i) {
            $compteur->noterAppel(BudgetAdzuna::SOURCE);
        }

        return new BudgetAdzuna($compteur, $this->createStub(RechercheRepository::class), $horloge, $quota);
    }

    public function testIntervalleSEtaleSurLeMois(): void
    {
        // 31 jours restants, 5 appels, un critère : 31 j / 5 (15 h de jour par jour, converties en temps réel).
        self::assertSame(31 * 86400 / 5, $this->budget(5, '2026-12-01 00:00:00')->intervalle());
    }

    public function testQuotaDe25EnDebutDeMoisDonneEnviron29Heures(): void
    {
        $intervalle = $this->budget(25, '2026-12-01 08:00:00')->intervalle();

        self::assertGreaterThan(28 * 3600, $intervalle);
        self::assertLessThan(30 * 3600, $intervalle, 'environ un jour : c\'est voulu avec un quota aussi petit');
    }

    public function testGrosQuotaDonneLePlancherDeQuatreHeures(): void
    {
        self::assertSame(4 * 3600, $this->budget(1000, '2026-12-01 08:00:00')->intervalle());
    }

    public function testLIntervalleSeRecalculeAvecLesAppelsRestants(): void
    {
        $neuf = $this->budget(25, '2026-12-15 08:00:00')->intervalle();
        $entame = $this->budget(25, '2026-12-15 08:00:00', 20)->intervalle();

        self::assertGreaterThan($neuf, $entame, 'moins d\'appels restants : on espace davantage');
    }

    public function testErreurHttpSansFuiteDeCle(): void
    {
        $source = $this->source(new MockResponse('{}', ['http_code' => 401]));

        try {
            $source->chercher(new CritereRecherche('PHP', true));
            self::fail('Une ErreurSource était attendue.');
        } catch (ErreurSource $e) {
            self::assertStringContainsString('HTTP 401', $e->getMessage());
            self::assertStringNotContainsString('cle-secrete', $e->getMessage());
        }
    }
}
