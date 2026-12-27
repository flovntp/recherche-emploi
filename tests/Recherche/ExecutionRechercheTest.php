<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Configuration\CoffreSecrets;
use App\Offre\Source\RechercheIa;
use App\Tests\Support\FournisseurWebFactice;
use Symfony\Component\Clock\MockClock;
use App\FranceTravail\GeocodeurCommune;
use App\FranceTravail\JetonFranceTravail;
use App\Offre\Source\FranceTravailOffres;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use App\Offre\ChercheLesOffres;
use App\Offre\ErreurSource;
use App\Offre\ResultatSource;
use App\Offre\OffreBrute;
use App\Offre\RegistreSources;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use App\Recherche\ExecutionRecherche;
use App\Recherche\NouvellesOffresTrouvees;
use App\Recherche\Recherche;
use App\Recherche\ZoneParDefaut;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class ExecutionRechercheTest extends BaseDeDonneesTestCase
{
    /** @var list<NouvellesOffresTrouvees> */
    private array $annonces = [];

    /** @param list<SourceOffres> $sources */
    private function execution(array $sources, string $villeEnv = '', string $rayonEnv = ''): ExecutionRecherche
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(NouvellesOffresTrouvees::class, function (NouvellesOffresTrouvees $e): void {
            $this->annonces[] = $e;
        });

        return new ExecutionRecherche(
            new RegistreSources($sources),
            $this->enregistreur(),
            new ZoneParDefaut(Montage::stockReglages(), $villeEnv, $rayonEnv),
            $this->em,
            $dispatcher,
        );
    }

    private function recherche(bool $remote, ?string $ville = null, ?int $rayon = null, string ...$intitules): Recherche
    {
        $recherche = new Recherche();
        $recherche->setIntitules([] === $intitules ? ['Développeur PHP'] : $intitules);
        $recherche->setRemote($remote);
        $recherche->setVille($ville);
        $recherche->setRayonKm($rayon);
        $this->em->persist($recherche);

        return $recherche;
    }

    private function source(string $id, ?\Throwable $erreur = null): SourceFactice
    {
        return new SourceFactice($id, $erreur);
    }

    public function testEnregistreLesOffresAnnonceLesNouvellesEtNoteLExecution(): void
    {
        $source = $this->source('adzuna');
        $recherche = $this->recherche(true, null, null, 'Développeur PHP', 'Consultant Symfony');

        $resultat = $this->execution([$source])->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(2, $resultat->nouvelles);
        self::assertSame(['adzuna'], $resultat->sourcesAvecOffres);
        self::assertSame(2, $recherche->getDernieresNouvelles());
        self::assertSame('2026-12-24 08:00', $recherche->getDerniereExecution()?->format('Y-m-d H:i'));
        self::assertNull($recherche->getDerniereErreur());
        self::assertCount(1, $this->annonces);
        self::assertSame(2, $this->annonces[0]->nombre);
        self::assertSame($recherche, $this->annonces[0]->recherche);
        self::assertCount(2, $source->criteres);
        self::assertTrue($source->criteres[0]->remote);
        self::assertNull($source->criteres[0]->ville);
    }

    public function testSecondeExecutionNAnnonceRien(): void
    {
        $execution = $this->execution([$this->source('adzuna')]);
        $recherche = $this->recherche(true);
        $execution->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));
        $this->annonces = [];

        $resultat = $execution->executer($recherche, new \DateTimeImmutable('2026-12-24 14:00:00'));

        self::assertSame(0, $resultat->nouvelles);
        self::assertSame([], $this->annonces);
        self::assertSame(0, $recherche->getDernieresNouvelles());
    }

    public function testLaZoneParDefautCompleteVilleEtRayon(): void
    {
        $source = $this->source('adzuna');
        $this->execution([$source], 'Exempleville', '25')->executer($this->recherche(false), new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame('Exempleville', $source->criteres[0]->ville);
        self::assertSame(25, $source->criteres[0]->rayonKm);
    }

    public function testVilleDeLaRechercheAvantLaVilleParDefaut(): void
    {
        $source = $this->source('adzuna');
        $this->execution([$source], 'Exempleville', '25')->executer($this->recherche(false, 'Testville', 10), new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame('Testville', $source->criteres[0]->ville);
        self::assertSame(10, $source->criteres[0]->rayonKm);
    }

    public function testSansVilleLErreurEstExplicite(): void
    {
        $source = $this->source('adzuna');
        $recherche = $this->recherche(false);

        $resultat = $this->execution([$source])->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame([], $source->criteres);
        self::assertStringContainsString('Aucune ville', $resultat->erreurs[0]);
        self::assertStringContainsString('Aucune ville', (string) $recherche->getDerniereErreur());
    }

    public function testUneSourceEnErreurNeBloquePasLesAutres(): void
    {
        $recherche = $this->recherche(true);

        $resultat = $this->execution([$this->source('france_travail', new ErreurSource('France Travail est injoignable.')), $this->source('adzuna')])
            ->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(1, $resultat->nouvelles);
        self::assertSame(['france_travail'], $resultat->sourcesEnErreur);
        self::assertSame(['adzuna'], $resultat->sourcesAvecOffres);
        self::assertSame('France Travail est injoignable.', $recherche->getDerniereErreur());
    }

    public function testOffresFranceTravailRefuseesNeNotentAucuneErreurPuisSontSautees(): void
    {
        $appelsJeton = 0;
        $client = new MockHttpClient(function () use (&$appelsJeton): MockResponse {
            ++$appelsJeton;

            return new MockResponse('{"error":"invalid_scope"}', ['http_code' => 400]);
        }, 'https://api.exemple.test');
        $jeton = new JetonFranceTravail($client, new ArrayAdapter(), Montage::coffre([
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => 'id-fictif',
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'secret-fictif',
        ]), 'https://auth.exemple.test/token');
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[]'), 'https://geo.exemple.test'), new ArrayAdapter());
        $execution = $this->execution([new FranceTravailOffres($client, $jeton, $geo, 'scope-offres'), $this->source('adzuna')]);
        $recherche = $this->recherche(true);

        foreach ([1, 2] as $fois) {
            $resultat = $execution->executer($recherche, new \DateTimeImmutable('2026-12-24 08:0'.$fois.':00'));
            self::assertSame([], $resultat->erreurs);
            self::assertSame([], $resultat->sourcesEnErreur);
            self::assertNull($recherche->getDerniereErreur());
        }
        self::assertSame(1, $appelsJeton, 'plus d\'appel à France Travail tant que le refus est mémorisé');
    }

    public function testLaRechercheIaNeTourneQueDansLaVeille(): void
    {
        $fournisseur = new FournisseurWebFactice(['offres' => [[
            'intitule' => 'Développeur PHP', 'date_publication' => '2026-12-23', 'url' => 'https://exemple.test/offres/1',
        ]]]);
        $source = new RechercheIa(Montage::registre($fournisseur), new ArrayAdapter(), new MockClock('2026-12-24 08:00:00'));
        $execution = $this->execution([$source]);
        $recherche = $this->recherche(true);

        $guidage = $execution->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));
        self::assertSame(0, $fournisseur->appels, 'ni requête web ni guidage n\'appellent l\'IA');
        self::assertSame([], $guidage->erreurs);
        self::assertSame(0, $guidage->nouvelles);

        $veille = $execution->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'), true);
        self::assertSame(1, $fournisseur->appels);
        self::assertSame(1, $veille->nouvelles);
        self::assertSame(['ia'], $veille->sourcesTronquees, 'incomplet : rien ne peut expirer');
    }

    public function testSansSourceConfiguree(): void
    {
        $resultat = $this->execution([new SourceFactice('adzuna', null, false)])->executer($this->recherche(true), new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(0, $resultat->nouvelles);
        self::assertSame([ExecutionRecherche::AUCUNE_SOURCE], $resultat->erreurs);
    }

    public function testRechercheParVilleAvecSeulementUneSourceRemoteDonneLeMessage(): void
    {
        $recherche = $this->recherche(false, 'Exempleville', 20);

        $resultat = $this->execution([new SourceFactice('remotive', null, true, true)])->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(0, $resultat->nouvelles);
        self::assertSame([ExecutionRecherche::AUCUNE_SOURCE], $resultat->erreurs);
        self::assertStringContainsString('ADZUNA_APP_ID', (string) $recherche->getDerniereErreur());
    }

    public function testRechercheFullRemoteAvecSeulementUneSourceRemoteSansMessage(): void
    {
        $recherche = $this->recherche(true);

        $resultat = $this->execution([new SourceFactice('remotive', null, true, true)])->executer($recherche, new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(1, $resultat->nouvelles);
        self::assertSame([], $resultat->erreurs);
        self::assertNull($recherche->getDerniereErreur());
    }

    public function testUneSourceTronqueeEstSignalee(): void
    {
        $sources = [new SourceFactice('adzuna', null, true, false, false), $this->source('france_travail')];

        $resultat = $this->execution($sources)->executer($this->recherche(true), new \DateTimeImmutable('2026-12-24 08:00:00'));

        self::assertSame(['adzuna'], $resultat->sourcesTronquees);
    }
}

/** Source de test : renvoie une offre par intitulé, ou échoue. */
final class SourceFactice implements SourceOffres
{
    use ChercheLesOffres;

    /** @var list<CritereRecherche> */
    public array $criteres = [];

    public function __construct(
        private readonly string $id,
        private readonly ?\Throwable $erreur = null,
        private readonly bool $configuree = true,
        private readonly bool $remoteSeulement = false,
        private readonly bool $complet = true,
    ) {
    }

    public function identifiant(): string
    {
        return $this->id;
    }

    public function nom(): string
    {
        return ucfirst($this->id);
    }

    public function estConfiguree(): bool
    {
        return $this->configuree;
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return !$this->remoteSeulement || $critere->remote;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        $this->criteres[] = $critere;
        if (null !== $this->erreur) {
            throw $this->erreur;
        }

        return new ResultatSource([new OffreBrute($this->id, md5($critere->intitule), $critere->intitule, 'Acme', $critere->ville, $critere->remote)], $this->complet);
    }
}
