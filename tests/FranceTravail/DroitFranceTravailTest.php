<?php

declare(strict_types=1);

namespace App\Tests\FranceTravail;

use App\Configuration\CoffreSecrets;
use App\Evenement\FranceTravailEvenements;
use App\FranceTravail\DroitNonAccorde;
use App\FranceTravail\GeocodeurCommune;
use App\FranceTravail\JetonFranceTravail;
use App\FranceTravail\TestFranceTravail;
use App\Offre\ErreurSource;
use App\Offre\Source\FranceTravailOffres;
use App\Recherche\CritereRecherche;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Droit non accordé par France Travail (scope refusé) : jeton, recherche planifiée et bouton « Tester ». */
final class DroitFranceTravailTest extends TestCase
{
    private const URL_JETON = 'https://auth.exemple.test/token';
    private const SCOPE_OFFRES = 'scope-offres';
    private const SCOPE_EVENEMENTS = 'scope-evenements';
    private const INVALID_SCOPE = '{"error":"invalid_scope","error_description":"scope refuse"}';
    private const INVALID_CLIENT = '{"error":"invalid_client","error_description":"identifiants faux"}';
    private const JETON_OK = '{"access_token":"jeton-fictif","expires_in":1499}';

    /** @var list<string> scopes demandés au service de jeton */
    private array $jetons = [];
    private int $recherches = 0;

    /** @param array<string, string> $reponses corps du jeton par scope ; 400 si le corps contient « error » */
    private function client(array $reponses): MockHttpClient
    {
        return new MockHttpClient(function (string $methode, string $url, array $options) use ($reponses): MockResponse {
            if (self::URL_JETON !== $url) {
                ++$this->recherches;

                return new MockResponse('{"resultats":[]}');
            }
            parse_str((string) $options['body'], $corps);
            $scope = (string) $corps['scope'];
            $this->jetons[] = $scope;
            $reponse = $reponses[$scope] ?? self::JETON_OK;

            return new MockResponse($reponse, ['http_code' => str_contains($reponse, 'error') ? 400 : 200]);
        }, 'https://api.exemple.test');
    }

    private function jeton(MockHttpClient $client): JetonFranceTravail
    {
        return new JetonFranceTravail($client, new ArrayAdapter(), Montage::coffre([
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => 'id-fictif',
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'secret-fictif',
        ]), self::URL_JETON);
    }

    private function offres(MockHttpClient $client, JetonFranceTravail $jeton): FranceTravailOffres
    {
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[{"code":"99999"}]'), 'https://geo.exemple.test'), new ArrayAdapter());

        return new FranceTravailOffres($client, $jeton, $geo, self::SCOPE_OFFRES);
    }

    private function evenements(MockHttpClient $client, JetonFranceTravail $jeton): FranceTravailEvenements
    {
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[]'), 'https://geo.exemple.test'), new ArrayAdapter());

        return new FranceTravailEvenements($client, $jeton, $geo, self::SCOPE_EVENEMENTS, '/evenements');
    }

    /** @param array<string, string> $reponses */
    private function test(array $reponses): TestFranceTravail
    {
        $client = $this->client($reponses);
        $jeton = $this->jeton($client);

        return new TestFranceTravail($this->evenements($client, $jeton), $this->offres($client, $jeton), Montage::coffre([]));
    }

    public function testScopeRefuseLeveDroitNonAccorde(): void
    {
        $jeton = $this->jeton($this->client([self::SCOPE_OFFRES => self::INVALID_SCOPE]));

        $this->expectException(DroitNonAccorde::class);
        $this->expectExceptionMessage('France Travail n\'a pas accordé l\'accès à l\'API « Offres » à votre application');
        $jeton->jeton(self::SCOPE_OFFRES, 'l\'API « Offres »');
    }

    public function testIdentifiantsFauxResteUneErreurOrdinaire(): void
    {
        $jeton = $this->jeton($this->client([self::SCOPE_OFFRES => self::INVALID_CLIENT]));

        try {
            $jeton->jeton(self::SCOPE_OFFRES);
            self::fail('Une ErreurSource était attendue.');
        } catch (ErreurSource $e) {
            self::assertNotInstanceOf(DroitNonAccorde::class, $e);
            self::assertStringContainsString('invalid_client', $e->getMessage());
        }
    }

    public function testRechercheAvecOffresRefuseesSansErreurPuisPlusAucunAppel(): void
    {
        $client = $this->client([self::SCOPE_OFFRES => self::INVALID_SCOPE]);
        $source = $this->offres($client, $this->jeton($client));
        $critere = new CritereRecherche('PHP', true);

        self::assertTrue($source->accepte($critere));
        $resultat = $source->rechercher($critere);

        self::assertSame([], $resultat->offres);
        self::assertTrue($resultat->complet);
        self::assertTrue($source->estConfiguree(), 'les identifiants sont bons : la source reste configurée');
        self::assertFalse($source->accepte($critere), 'le refus est mémorisé : la source est sautée');
        self::assertSame([self::SCOPE_OFFRES], $this->jetons, 'un seul appel au service de jeton');
        self::assertSame(0, $this->recherches);
    }

    public function testChangerLIdentifiantEffaceLeRefusMemorise(): void
    {
        $jeton = $this->jeton($this->client([]));
        $jeton->memoriserRefus(self::SCOPE_OFFRES);
        self::assertTrue($jeton->refusMemorise(self::SCOPE_OFFRES));

        $autre = new JetonFranceTravail($this->client([]), new ArrayAdapter(), Montage::coffre([
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => 'autre-id-fictif',
            CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'secret-fictif',
        ]), self::URL_JETON);
        self::assertFalse($autre->refusMemorise(self::SCOPE_OFFRES));
    }

    public function testTesterEvenementsEtOffresOk(): void
    {
        $resultat = $this->test([])->tester();

        self::assertTrue($resultat->reussi);
        self::assertSame('France Travail répond correctement (offres et événements).', $resultat->message);
    }

    public function testTesterEvenementsOkOffresRefusees(): void
    {
        $resultat = $this->test([self::SCOPE_OFFRES => self::INVALID_SCOPE])->tester();

        self::assertTrue($resultat->reussi);
        self::assertSame('France Travail répond pour les événements. Les offres d\'emploi ne sont pas accordées à votre application (accès restreint) : Adzuna s\'en charge.', $resultat->message);
    }

    public function testTesterEvenementsRefusesOffresOk(): void
    {
        $resultat = $this->test([self::SCOPE_EVENEMENTS => self::INVALID_SCOPE])->tester();

        self::assertTrue($resultat->reussi);
        self::assertStringStartsWith('France Travail répond pour les offres d\'emploi. Les événements ne sont pas accordés', $resultat->message);
    }

    public function testTesterToutRefuseEchoue(): void
    {
        $resultat = $this->test([self::SCOPE_OFFRES => self::INVALID_SCOPE, self::SCOPE_EVENEMENTS => self::INVALID_SCOPE])->tester();

        self::assertFalse($resultat->reussi);
        self::assertStringContainsString('n\'a pas accordé l\'accès', $resultat->message);
    }

    public function testTesterIdentifiantsFauxEchoue(): void
    {
        $resultat = $this->test([self::SCOPE_OFFRES => self::INVALID_CLIENT, self::SCOPE_EVENEMENTS => self::INVALID_CLIENT])->tester();

        self::assertFalse($resultat->reussi);
        self::assertStringContainsString('invalid_client', $resultat->message);
    }

    public function testTesterOffresEnPanneAvecEvenementsOkEchoue(): void
    {
        $resultat = $this->test([self::SCOPE_OFFRES => '{"error":"server_error"}'])->tester();

        self::assertFalse($resultat->reussi);
    }
}
