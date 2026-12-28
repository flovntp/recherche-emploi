<?php

declare(strict_types=1);

namespace App\Tests\Evenement;

use App\Evenement\ActualisationEvenements;
use App\Evenement\ChoixVille;
use App\Evenement\EvenementBrut;
use App\Evenement\FranceTravailEvenements;
use App\Evenement\ImporteurEvenements;
use App\Evenement\TypeEvenement;
use App\FranceTravail\GeocodeurCommune;
use App\Configuration\CoffreSecrets;
use App\FranceTravail\JetonFranceTravail;
use App\Recherche\Recherche;
use App\Recherche\ZoneParDefaut;
use App\Reglages\StockReglages;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EvenementsTest extends BaseDeDonneesTestCase
{
    private const URL_JETON = 'https://auth.exemple.test/token';

    /** @var list<string> */
    private array $urls = [];

    /** @var list<array{string, string, string}> méthode, URL, corps de chaque recherche */
    private array $recherches = [];

    private function source(?string $identifiant = 'id-fictif'): FranceTravailEvenements
    {
        $client = new MockHttpClient(function (string $methode, string $url, array $options): MockResponse {
            $this->urls[] = $url;
            if (self::URL_JETON !== $url) {
                $this->recherches[] = [$methode, $url, (string) ($options['body'] ?? '')];
            }
            if (self::URL_JETON === $url) {
                return new MockResponse('{"access_token":"jeton-fictif","expires_in":1499}');
            }

            return new MockResponse((string) file_get_contents(__DIR__.'/../Fixtures/france_travail/evenements.json'));
        }, 'https://api.exemple.test');
        $cache = new ArrayAdapter();
        $jeton = new JetonFranceTravail($client, $cache, Montage::coffre([CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => $identifiant, CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'secret-fictif']), self::URL_JETON);
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[{"centre":{"type":"Point","coordinates":[2.5,48.5]}}]'), 'https://geo.exemple.test'), $cache);

        return new FranceTravailEvenements($client, $jeton, $geo, 'scope-evenements', '/partenaire/evenements/v1/mee/evenements');
    }

    private function actualisation(FranceTravailEvenements $source, string $villeEnv = ''): ActualisationEvenements
    {
        return new ActualisationEvenements(
            $source,
            new ImporteurEvenements($this->em, $this->evenements()),
            $this->recherches(),
            new ZoneParDefaut(Montage::stockReglages(), $villeEnv, ''),
        );
    }

    public function testMappeLesEvenements(): void
    {
        $evenements = $this->source()->chercher('Exempleville', 30);

        self::assertCount(3, $evenements, 'l\'événement sans date est ignoré');
        self::assertSame('101', $evenements[0]->idExterne);
        self::assertSame(TypeEvenement::Salon, $evenements[0]->type);
        self::assertSame('Exempleville (99000)', $evenements[0]->lieu);
        self::assertSame('https://exemple.test/salon', $evenements[0]->url);
        self::assertSame(
            (new \DateTimeImmutable('2027-01-14T08:00:00+00:00'))->getTimestamp(),
            $evenements[0]->date->getTimestamp(),
        );
        self::assertSame(date_default_timezone_get(), $evenements[0]->date->getTimezone()->getName());
        self::assertSame(TypeEvenement::JobDating, $evenements[1]->type);
        self::assertSame('Exempleville', $evenements[1]->lieu);
        self::assertNull($evenements[1]->url);
        self::assertSame('À distance', $evenements[2]->lieu);
    }

    public function testRechercheEnPostAvecPositionEtRayon(): void
    {
        $this->source()->chercher('Exempleville', 25);

        self::assertCount(1, $this->recherches);
        [$methode, $url, $corps] = $this->recherches[0];
        self::assertSame('POST', $methode);
        self::assertStringContainsString('/partenaire/evenements/v1/mee/evenements', $url);
        self::assertStringContainsString('size=100', $url);
        $json = json_decode($corps, true);
        self::assertSame(48.5, $json['latitude']);
        self::assertSame(2.5, $json['longitude']);
        self::assertSame(25, $json['rayon']);
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $json['dateDebut']);
    }

    public function testTypes(): void
    {
        self::assertSame(TypeEvenement::Forum, TypeEvenement::depuisLibelle('Forum emploi'));
        self::assertSame(TypeEvenement::JobDating, TypeEvenement::depuisLibelle('JOB_DATING'));
        self::assertSame(TypeEvenement::Reunion, TypeEvenement::depuisLibelle('Réunion d\'information'));
        self::assertSame(TypeEvenement::Salon, TypeEvenement::depuisLibelle('Salon en ligne'));
        self::assertSame(TypeEvenement::JobDating, TypeEvenement::depuisLibelle('Job Dating'));
        self::assertSame(TypeEvenement::Forum, TypeEvenement::depuisLibelle('Forum'));
        self::assertSame(TypeEvenement::Reunion, TypeEvenement::depuisLibelle('Visites d\'entreprise'));
        self::assertSame(TypeEvenement::Reunion, TypeEvenement::depuisLibelle(''));
    }

    public function testImportConserveLeSuivi(): void
    {
        $importeur = new ImporteurEvenements($this->em, $this->evenements());
        $brut = new EvenementBrut('france_travail', 'EV1', 'Salon', TypeEvenement::Salon, new \DateTimeImmutable('2027-01-14 09:00'), 'Exempleville');

        self::assertSame(1, $importeur->importer([$brut, $brut]));
        $evenement = $this->evenements()->findAll()[0];
        $evenement->setSuivi(true);
        $this->em->flush();

        $modifie = new EvenementBrut('france_travail', 'EV1', 'Salon (nouveau titre)', TypeEvenement::Salon, new \DateTimeImmutable('2027-01-15 09:00'), 'Exempleville');
        self::assertSame(0, $importeur->importer([$modifie]));
        self::assertCount(1, $this->evenements()->findAll());
        self::assertSame('Salon (nouveau titre)', $evenement->getTitre());
        self::assertTrue($evenement->isSuivi());
    }

    public function testListeAVenirFiltreParTypeEtSuivi(): void
    {
        $importeur = new ImporteurEvenements($this->em, $this->evenements());
        $importeur->importer([
            new EvenementBrut('france_travail', 'P', 'Passé', TypeEvenement::Salon, new \DateTimeImmutable('2026-12-01 09:00')),
            new EvenementBrut('france_travail', 'S', 'Salon', TypeEvenement::Salon, new \DateTimeImmutable('2027-01-14 09:00')),
            new EvenementBrut('france_travail', 'F', 'Forum', TypeEvenement::Forum, new \DateTimeImmutable('2027-01-10 09:00')),
        ]);
        $this->evenements()->trouverParExterne('france_travail', 'F')?->setSuivi(true);
        $this->em->flush();
        $maintenant = new \DateTimeImmutable('2026-12-24 10:00:00');

        $titres = static fn (array $liste): array => array_map(static fn ($e): string => $e->getTitre(), $liste);
        self::assertSame(['Forum', 'Salon'], $titres($this->evenements()->aVenir($maintenant, null, false)));
        self::assertSame(['Salon'], $titres($this->evenements()->aVenir($maintenant, TypeEvenement::Salon, false)));
        self::assertSame(['Forum'], $titres($this->evenements()->aVenir($maintenant, null, true)));
        self::assertSame(1, $this->evenements()->compterSuivis($maintenant));
    }

    public function testActualisationSansIdentifiants(): void
    {
        $bilan = $this->actualisation($this->source(null))->actualiser();

        self::assertSame([ActualisationEvenements::NON_CONFIGUREE], $bilan['erreurs']);
        self::assertStringContainsString('France Travail n\'est pas encore connecté', ActualisationEvenements::NON_CONFIGUREE);
        self::assertSame([], $this->urls, 'aucun appel réseau sans identifiants');
    }

    public function testActualisationUtiliseLaZoneDesRecherches(): void
    {
        $zone = new Recherche();
        $zone->setIntitules(['PHP']);
        $zone->setRemote(false);
        $zone->setVille('Exempleville');
        $zone->setRayonKm(30);
        $doublon = clone $zone;
        $remote = new Recherche();
        $remote->setIntitules(['PHP']);
        foreach ([$zone, $doublon, $remote] as $r) {
            $this->em->persist($r);
        }
        $this->em->flush();

        $actualisation = $this->actualisation($this->source());
        self::assertSame([['Exempleville', 30]], $actualisation->zones());
        $bilan = $actualisation->actualiser();

        self::assertSame(3, $bilan['crees']);
        self::assertSame([], $bilan['erreurs']);
    }

    public function testLaVilleChoisiePasseAvantCellesDesRecherches(): void
    {
        $recherche = new Recherche();
        $recherche->setIntitules(['PHP']);
        $recherche->setRemote(false);
        $recherche->setVille('Exempleville');
        $this->em->persist($recherche);
        $this->em->flush();

        $this->choix()->choisir('Autreville');

        self::assertSame([['Autreville', null]], (new ActualisationEvenements(
            $this->source(),
            new ImporteurEvenements($this->em, $this->evenements()),
            $this->recherches(),
            new ZoneParDefaut(new StockReglages($this->em), '', ''),
        ))->zones());
    }

    public function testChangerDeVilleNeGardeQueLesEvenementsSuivis(): void
    {
        $importeur = new ImporteurEvenements($this->em, $this->evenements());
        $importeur->importer([
            new EvenementBrut('france_travail', 'ancien', 'Ancien', TypeEvenement::Salon, new \DateTimeImmutable('2027-01-14 09:00')),
            new EvenementBrut('france_travail', 'suivi', 'Suivi', TypeEvenement::Forum, new \DateTimeImmutable('2027-01-10 09:00')),
        ]);
        $this->evenements()->trouverParExterne('france_travail', 'suivi')?->setSuivi(true);
        $this->em->flush();

        $resultat = $this->choix()->choisir('  autreville ');

        self::assertSame(['ville' => 'Autreville', 'trouves' => 3], $resultat);
        self::assertNull($this->evenements()->trouverParExterne('france_travail', 'ancien'));
        self::assertNotNull($this->evenements()->trouverParExterne('france_travail', 'suivi'));
        self::assertCount(4, $this->evenements()->findAll());
    }

    private function choix(): ChoixVille
    {
        $reglages = new StockReglages($this->em);
        $geo = new GeocodeurCommune(new MockHttpClient(new MockResponse('[{"nom":"Autreville"}]'), 'https://geo.exemple.test'), new ArrayAdapter());

        return new ChoixVille($geo, $this->source(), new ImporteurEvenements($this->em, $this->evenements()), $this->evenements(), $reglages, new ZoneParDefaut($reglages, '', ''), $this->em);
    }

    public function testActualisationSansZone(): void
    {
        self::assertSame([ActualisationEvenements::AUCUNE_ZONE], $this->actualisation($this->source())->actualiser()['erreurs']);
    }
}
