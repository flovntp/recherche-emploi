<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\Metier;
use App\Bibliotheque\StockagePdf;
use App\Controller\TelechargementController;
use App\Profil\DepotCv;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Les téléchargements passent par un identifiant en base : inconnu → 404, jamais de chemin lu dans la requête. */
final class TelechargementTest extends WebTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-telechargement-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function adressesInconnues(): iterable
    {
        yield 'CV de base' => ['/bibliotheque/metier/999/cv.pdf'];
        yield 'CV de variante' => ['/bibliotheque/variante/999/cv.pdf'];
        yield 'lettre' => ['/bibliotheque/variante/999/lettre.pdf'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adressesInconnues')]
    public function testUnIdentifiantInconnuRenvoie404(string $adresse): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

        $client->request('GET', $adresse);

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnCheminNEstJamaisLuDansLaRequete(): void
    {
        $client = static::createClient();

        $client->request('GET', '/bibliotheque/metier/..%2F..%2Fapp.db/cv.pdf');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLePdfEstServiEnPieceJointeAvecLeNomDuFichier(): void
    {
        $chemin = 'cv/architecte-ia/base/CV_ArchitecteIa_CamilleExemple.pdf';
        $stockage = new StockagePdf(new DepotCv($this->dossier));
        $stockage->ecrire($chemin, '%PDF-1.4 contenu fictif');
        $metier = new Metier('Architecte IA', 'architecte-ia', new \DateTimeImmutable('2026-12-24'));
        $metier->definirBase(\App\Bibliotheque\ContenuCv::depuisTableau([]), $chemin, new \DateTimeImmutable('2026-12-24'));

        $reponse = (new TelechargementController($stockage))->cvBase($metier);

        self::assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $disposition = (string) $reponse->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString('CV_ArchitecteIa_CamilleExemple.pdf', $disposition);
        self::assertSame('%PDF-1.4 contenu fictif', $reponse->getContent());
    }

    public function testUnFichierAbsentDuDisqueRenvoie404(): void
    {
        $metier = new Metier('Architecte IA', 'architecte-ia', new \DateTimeImmutable('2026-12-24'));
        $metier->definirBase(\App\Bibliotheque\ContenuCv::depuisTableau([]), 'cv/architecte-ia/base/absent.pdf', new \DateTimeImmutable('2026-12-24'));

        $this->expectException(NotFoundHttpException::class);
        (new TelechargementController(new StockagePdf(new DepotCv($this->dossier))))->cvBase($metier);
    }
}
