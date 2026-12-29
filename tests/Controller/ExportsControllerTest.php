<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\StatutCandidature;
use App\Tests\Support\Candidatures;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/** Page /exports et ses deux téléchargements. Candidatures fictives, horloge figée, périodes personnalisées. */
final class ExportsControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const DECEMBRE = ['periode' => 'perso', 'du' => '2026-12-01', 'au' => '2026-12-31'];
    private const RESULTAT = 'turbo-frame#exports-resultat';

    private string $dossier;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $this->dossier = sys_get_temp_dir().'/vntp-exports-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = $this->em();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        // « Plus tard » : sans configuration, les écrans renvoient vers le guidage.
        $jeton = $this->client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    private function enregistrer(StatutCandidature $statut, ?string $envoi = null, ?string $relance = null, ?string $entretien = null, string $entreprise = 'Acme'): void
    {
        $this->em()->persist(Candidatures::creer($statut, $envoi, $relance, $entretien, $entreprise));
        $this->em()->flush();
    }

    /** Deux candidatures envoyées en décembre : l'export contient deux lignes. */
    private function deuxEnvoyees(): void
    {
        $this->enregistrer(StatutCandidature::Envoyee, '2026-12-05', entreprise: 'Acme');
        $this->enregistrer(StatutCandidature::Envoyee, '2026-12-06', entreprise: 'Fictiva');
    }

    /** @param array<string, mixed> $parametres */
    private function ouvrir(array $parametres = self::DECEMBRE, string $page = '/exports'): Crawler
    {
        return $this->client->request('GET', $page.'?'.http_build_query($parametres));
    }

    /** @return list<string> valeurs des rubriques cochées */
    private function rubriquesCochees(Crawler $page): array
    {
        return $page->filter('input[name="rubriques[]"][checked]')->each(static fn (Crawler $c): string => (string) $c->attr('value'));
    }

    public function testLaPremiereVisiteCocheToutesLesRubriques(): void
    {
        $this->deuxEnvoyees();
        $page = $this->client->request('GET', '/exports');

        self::assertResponseIsSuccessful();
        self::assertCount(4, $page->filter('input[name="rubriques[]"]'));
        self::assertEqualsCanonicalizing(['candidatures', 'relances', 'entretiens', 'evenements'], $this->rubriquesCochees($page));
    }

    public function testLesDatesPersonnaliseesSontPrerempliesAvecLaPeriodeAffichee(): void
    {
        $this->deuxEnvoyees();
        $page = $this->client->request('GET', '/exports');

        self::assertSame('2026-11-16', $page->filter('input[name="du"]')->attr('value'));
        self::assertSame('2026-12-15', $page->filter('input[name="au"]')->attr('value'));
    }

    public function testChoisirSansRienCocherNeCocheAucuneRubrique(): void
    {
        $this->deuxEnvoyees();
        $page = $this->ouvrir([...self::DECEMBRE, 'choisi' => '1']);

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->rubriquesCochees($page));
        self::assertSelectorTextContains(self::RESULTAT, 'Rien à exporter pour cette période.');
    }

    public function testLesRubriquesChoisiesSontLesSeulesCochees(): void
    {
        $this->deuxEnvoyees();
        $page = $this->ouvrir([...self::DECEMBRE, 'choisi' => '1', 'rubriques' => ['relances', 'evenements']]);

        self::assertEqualsCanonicalizing(['relances', 'evenements'], $this->rubriquesCochees($page));
    }

    public function testLeResultatAnnonceLeNombreDeLignesEtOffreDesLiensDeTelechargement(): void
    {
        $this->deuxEnvoyees();

        $page = $this->ouvrir();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(self::RESULTAT, "L'export contiendra 2 lignes.");
        self::assertCount(1, $page->filter(self::RESULTAT.' a[href*="/exports/demarches.csv"]'));
        self::assertCount(1, $page->filter(self::RESULTAT.' a[href*="/exports/recapitulatif.pdf"]'));
        self::assertCount(0, $page->filter(self::RESULTAT.' button[disabled]'));
    }

    public function testLeResultatVideDesactiveLesTelechargements(): void
    {
        $this->enregistrer(StatutCandidature::Envoyee, '2026-10-05');

        $page = $this->ouvrir();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(self::RESULTAT, 'Rien à exporter pour cette période.');
        self::assertCount(2, $page->filter(self::RESULTAT.' button[disabled]'));
        self::assertCount(0, $page->filter(self::RESULTAT.' a[href*="/exports/"]'));
    }

    public function testSansAucuneCandidatureLaPageProposeDEnAjouterUne(): void
    {
        $page = $this->ouvrir();

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(1, $page->filter('a[href="/suivi/ajouter"]')->count());
    }

    public function testAvecDesCandidaturesLaPageNeProposePasDEnAjouterUne(): void
    {
        $this->deuxEnvoyees();

        self::assertCount(0, $this->ouvrir()->filter('a[href="/suivi/ajouter"]'));
    }

    public function testLesCandidaturesEnvoyeesSansDateSontSignalees(): void
    {
        $this->deuxEnvoyees();
        $this->enregistrer(StatutCandidature::Envoyee, entreprise: 'Fictive sans envoi');

        $this->ouvrir();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(self::RESULTAT, "1 candidature envoyée sans date d'envoi");
    }

    public function testAucunMessageSansCandidatureEnvoyeeSansDate(): void
    {
        $this->deuxEnvoyees();

        $this->ouvrir();

        self::assertSelectorTextNotContains(self::RESULTAT, "sans date d'envoi");
    }

    public function testUnePeriodeInvalideRenvoie422AvecLeMessage(): void
    {
        $this->deuxEnvoyees();
        $this->ouvrir(['periode' => 'perso', 'du' => '2026-12-31', 'au' => '2026-12-01']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'La date de début doit précéder la date de fin.');
    }

    public function testDesDatesManquantesRenvoient422AvecLeMessage(): void
    {
        $this->deuxEnvoyees();
        $this->ouvrir(['periode' => 'perso', 'du' => '2026-02-31', 'au' => '2026-03-05']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Choisissez une date de début et une date de fin.');
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function parametresMalFormes(): iterable
    {
        yield 'période en tableau' => [['periode' => ['mois']]];
        yield 'dates en tableau' => [['periode' => 'perso', 'du' => ['2026-12-01'], 'au' => ['2026-12-31']]];
        yield 'rubriques en texte' => [['rubriques' => 'candidatures', 'choisi' => '1']];
        yield 'rubriques imbriquées' => [['rubriques' => [['candidatures']], 'choisi' => '1']];
        yield 'rubrique inconnue' => [['rubriques' => ['inconnue'], 'choisi' => '1']];
        yield 'choisi en tableau' => [['choisi' => ['1']]];
    }

    /** @param array<string, mixed> $parametres */
    #[DataProvider('parametresMalFormes')]
    public function testDesParametresMalFormesNeFontJamaisUneErreur500(array $parametres): void
    {
        $this->ouvrir($parametres);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    /** @param array<string, mixed> $parametres */
    #[DataProvider('parametresMalFormes')]
    public function testDesParametresMalFormesNeCassentPasLesTelechargements(array $parametres): void
    {
        $this->ouvrir($parametres, '/exports/demarches.csv');
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());

        $this->ouvrir($parametres, '/exports/recapitulatif.pdf');
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public function testLeCsvEstTelechargeAvecSonTypeSonNomEtNosniff(): void
    {
        $this->deuxEnvoyees();

        $this->ouvrir(page: '/exports/demarches.csv');

        self::assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        self::assertStringStartsWith('text/csv', (string) $reponse->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', (string) $reponse->headers->get('Content-Disposition'));
        self::assertStringContainsString('demarches-2026-12-01-au-2026-12-31.csv', (string) $reponse->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));
        $contenu = (string) $reponse->getContent();
        self::assertStringStartsWith("\xEF\xBB\xBF", $contenu);
        self::assertStringContainsString('Fictiva', $contenu);
    }

    public function testLePdfEstTelechargeAvecSonTypeSonNomEtNosniff(): void
    {
        $this->deuxEnvoyees();

        $this->ouvrir(page: '/exports/recapitulatif.pdf');

        self::assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        self::assertStringStartsWith('application/pdf', (string) $reponse->headers->get('Content-Type'));
        self::assertStringContainsString('recapitulatif-2026-12-01-au-2026-12-31.pdf', (string) $reponse->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));
        self::assertStringStartsWith('%PDF', $this->contenuBinaire());
    }

    private function contenuBinaire(): string
    {
        $reponse = $this->client->getResponse();

        return $reponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($reponse->getFile()->getPathname()) : (string) $reponse->getContent();
    }

    /** @return iterable<string, array{string}> */
    public static function telechargements(): iterable
    {
        yield 'csv' => ['/exports/demarches.csv'];
        yield 'pdf' => ['/exports/recapitulatif.pdf'];
    }

    #[DataProvider('telechargements')]
    public function testUnTelechargementVideRenvoieVersLaPageAvecLesMemesParametres(string $page): void
    {
        $this->enregistrer(StatutCandidature::Envoyee, '2026-10-05');
        $parametres = [...self::DECEMBRE, 'choisi' => '1', 'rubriques' => ['candidatures', 'relances']];

        $this->ouvrir($parametres, $page);

        self::assertResponseStatusCodeSame(302);
        $adresse = parse_url((string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame('/exports', $adresse['path']);
        parse_str($adresse['query'] ?? '', $recus);
        self::assertEquals($parametres, $recus);
    }

    #[DataProvider('telechargements')]
    public function testUnTelechargementSurUnePeriodeInvalideRenvoieVersLaPage(string $page): void
    {
        $this->deuxEnvoyees();

        $this->ouvrir(['periode' => 'perso', 'du' => '2026-12-31', 'au' => '2026-12-01'], $page);

        self::assertResponseStatusCodeSame(302);
        self::assertStringStartsWith('/exports?', (string) $this->client->getResponse()->headers->get('Location'));
    }
}
