<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\EnregistreurOffres;
use App\Offre\OffreBrute;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/** Page /offres : le résumé de l'analyse remplace la description, qui reste repliée. Données fictives. */
final class ResumeOffreTest extends WebTestCase
{
    private const RESUME = 'Vous feriez <script>alert(1)</script> des API.';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-resume-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
    }

    protected function tearDown(): void
    {
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    public function testLeResumeSAfficheEchappeAvecLExtraitReplieEtLaDescriptionSeuleSinon(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        $maintenant = new \DateTimeImmutable();
        [$avec, $sans] = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([
            new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, description: 'Accroche une', texteComplet: 'Texte jamais affiché'),
            new OffreBrute('jobicy', '2', 'Développeur Symfony', 'Fictiva', remote: true, description: 'Accroche deux'),
        ], $maintenant)->offres;
        $analyse = new AnalyseConcordance($avec, $maintenant);
        $analyse->remplacer(70, [], [], [], 'profil', $maintenant, self::RESUME);
        $em->persist($analyse);
        $em->flush();

        // « Plus tard » : sans configuration, /offres renvoie vers le guidage.
        $jeton = $client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
        $page = $client->request('GET', '/offres');

        self::assertResponseIsSuccessful();
        $bloc = static fn (?int $id): Crawler => $page->filter('#offre-resume-'.$id);
        self::assertStringStartsWith(self::RESUME, $bloc($avec->getId())->filter('p.texte-replie')->text());
        self::assertSame('Accroche une', $bloc($avec->getId())->filter('details p')->text());
        self::assertStringStartsWith('Accroche deux', $bloc($sans->getId())->filter('p.texte-replie.petit')->text());
        self::assertCount(0, $bloc($sans->getId())->filter('details'));
        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringNotContainsString('Texte jamais affiché', $html);

        self::assertSame('2 offres 2 nouvelles', $page->filter('.filtres-tete p')->text());
        $filtree = $client->request('GET', '/offres?texte=fictiva');
        self::assertSame('1 offre 1 nouvelle', $filtree->filter('.filtres-tete p')->text(), 'les nouvelles se comptent dans la liste filtrée');
    }
}
