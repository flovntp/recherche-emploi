<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/** Les instructions libres pour l'IA, saisies dans Postuler : gardées, préremplies, limitées à 1000 caractères côté serveur. */
final class PostulerInstructionsTest extends NavigateurTestCase
{
    private Offre $offre;
    private Metier $metier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Développeur PHP senior');
        $this->metier = $this->metierPret();
    }

    private function generer(string $instructions): Crawler
    {
        $this->reponsesIa([BibliothequeCvTest::reponseVariante()]);

        return $this->client->request('POST', '/offres/'.$this->offre->getId().'/postuler', [
            '_token' => $this->jetonPostuler($this->offre),
            'metier' => (string) $this->metier->getId(),
            'instructions' => $instructions,
        ]);
    }

    private function varianteEnBase(): ?VarianteCv
    {
        $this->em()->clear();

        return $this->em()->getRepository(VarianteCv::class)->findOneBy([]);
    }

    /** @return iterable<string, array{string}> */
    public static function saisiesAcceptees(): iterable
    {
        yield 'mille caractères accentués' => [str_repeat('é', 1000)];
        yield 'fins de ligne \r\n comptées une fois' => [str_repeat('é', 998)."\r\né"];
        yield 'espaces autour retirés' => ['  '.str_repeat('é', 1000).'  '];
    }

    public function testLesInstructionsSontGardeesAvecLaVarianteEtPrerempliesALaRegeneration(): void
    {
        $this->generer('Insister sur Symfony.');

        self::assertSame('Insister sur Symfony.', $this->varianteEnBase()?->getInstructions());
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId().'/postuler?metier='.$this->metier->getId());
        self::assertSame('Insister sur Symfony.', trim($this->cadre($page, $this->offre)->filter('textarea[name="instructions"]')->text()));
    }

    public function testDesInstructionsVidesDonnentNull(): void
    {
        $this->generer("  \n ");

        self::assertNull($this->varianteEnBase()?->getInstructions());
    }

    #[DataProvider('saisiesAcceptees')]
    public function testUneSaisieDeMilleCaracteresAuPlusEstAcceptee(string $saisie): void
    {
        $this->generer($saisie);

        self::assertResponseStatusCodeSame(303);
        self::assertNotNull($this->varianteEnBase());
    }

    public function testMilleEtUnCaracteresSontRefusesSansAppelerLIaEtLaSaisieEstGardee(): void
    {
        $saisie = str_repeat('é', 1001);
        $appels = count($this->ia->prompts);

        $page = $this->generer($saisie);

        self::assertResponseStatusCodeSame(422);
        self::assertCount($appels, $this->ia->prompts);
        self::assertSame($saisie, trim($this->cadre($page, $this->offre)->filter('textarea[name="instructions"]')->text()));
        self::assertNull($this->varianteEnBase());
    }

    public function testUnCaractereDePlusAvecUneFinDeLigneDepasseLaLimite(): void
    {
        $this->generer(str_repeat('é', 999)."\r\n".'é');

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->varianteEnBase());
    }

    public function testLEcranAnnonceLaLimiteDesInstructions(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId().'/postuler?metier='.$this->metier->getId());

        $champ = $this->cadre($page, $this->offre)->filter('textarea[name="instructions"]');
        self::assertCount(1, $champ);
        self::assertSame('1000', $champ->attr('maxlength'));
    }
}
