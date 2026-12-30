<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Bibliotheque\ContenuCv;
use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/** Pages de relecture du CV de base, du CV adapté et de la lettre (GET) : titre, document, retour, téléchargement, partage. */
final class ApercuDocumentTest extends NavigateurTestCase
{
    private const SCRIPT = '<script>alert(1)</script>';
    private const SCRIPT_ECHAPPE = '&lt;script&gt;alert(1)&lt;/script&gt;';

    private Metier $metier;
    private Offre $offre;
    private VarianteCv $variante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->metier = $this->metierPret('Architecte IA');
        $this->offre = $this->offre('Architecte IA senior', 'Acme');
        $this->variante = $this->varianteGeneree($this->metier, $this->offre);
    }

    private function adresseBase(): string
    {
        return '/bibliotheque/metier/'.$this->metier->getId().'/cv';
    }

    private function adresseCv(): string
    {
        return '/bibliotheque/variante/'.$this->variante->getId().'/cv';
    }

    private function adresseLettre(): string
    {
        return '/bibliotheque/variante/'.$this->variante->getId().'/lettre';
    }

    /** @return iterable<string, array{string}> */
    public static function pagesDeRelecture(): iterable
    {
        yield 'CV de base' => ['base'];
        yield 'CV adapté' => ['cv'];
        yield 'lettre' => ['lettre'];
    }

    private function adresse(string $page): string
    {
        return match ($page) {
            'base' => $this->adresseBase(),
            'cv' => $this->adresseCv(),
            default => $this->adresseLettre(),
        };
    }

    private function ouvrir(string $page): Crawler
    {
        return $this->client->request('GET', $this->adresse($page));
    }

    private function texte(Crawler $noeud): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', $noeud->text())));
    }

    /** Modifie la variante (relue de la base : Doctrine est vidé entre deux requêtes). */
    private function modifierVariante(callable $modification): void
    {
        $variante = $this->em()->find(VarianteCv::class, $this->variante->getId());
        $modification($variante);
        $this->em()->flush();
    }

    public function testLesTroisPagesRepondentEtPortentLeTitreDEcran(): void
    {
        foreach (['base' => 'CV de base', 'cv' => 'CV adapté', 'lettre' => 'Lettre de motivation'] as $page => $titre) {
            $crawler = $this->ouvrir($page);

            self::assertResponseIsSuccessful();
            self::assertSame($titre, $this->texte($crawler->filter('.barre .titre')), $page);
        }
    }

    #[DataProvider('pagesDeRelecture')]
    public function testLaPageNAQuUnSeulH1(string $page): void
    {
        self::assertCount(1, $this->ouvrir($page)->filter('h1'));
    }

    #[DataProvider('pagesDeRelecture')]
    public function testLeDocumentCommenceParLeNomDuProfil(string $page): void
    {
        $feuille = $this->ouvrir($page)->filter('.feuille');

        self::assertCount(1, $feuille);
        self::assertStringContainsString('Camille Exemple', $feuille->text());
    }

    public function testLeCvDeBaseMontreLeContenuDuCv(): void
    {
        $feuille = $this->ouvrir('base')->filter('.feuille');

        self::assertStringContainsString('Spécialiste de l\'intégration d\'IA', $feuille->text());
        self::assertStringContainsString('Développeuse back-end', $feuille->text());
    }

    public function testLeCvAdapteMontreLeContenuDeLaVariante(): void
    {
        $feuille = $this->ouvrir('cv')->filter('.feuille');

        self::assertStringContainsString('Adaptée à l\'offre de Globex Exemple.', $feuille->text());
        self::assertStringContainsString('Développeuse back-end', $feuille->text());
    }

    public function testLaLettreMontreLEntrepriseEtLeTexte(): void
    {
        $feuille = $this->ouvrir('lettre')->filter('.feuille');

        self::assertStringContainsString('Acme', $feuille->text());
        self::assertStringContainsString('Architecte IA senior', $feuille->text(), 'l\'objet reprend l\'intitulé de l\'offre');
        self::assertStringContainsString('Votre offre m\'intéresse beaucoup.', $feuille->text());
    }

    public function testUnTexteDeLettreContenantDuHtmlEstEchappe(): void
    {
        $this->modifierVariante(fn (VarianteCv $v) => $v->remplacerLettre(self::SCRIPT, new \DateTimeImmutable('2026-12-27 10:00:00')));

        $page = $this->ouvrir('lettre');

        self::assertCount(0, $page->filter('.feuille script'));
        self::assertStringContainsString(self::SCRIPT_ECHAPPE, $this->contenu());
        self::assertStringNotContainsString(self::SCRIPT, $this->contenu());
    }

    public function testUnCvContenantDuHtmlEstEchappe(): void
    {
        $contenu = ContenuCv::depuisTableau(['titre' => self::SCRIPT, 'accroche' => self::SCRIPT]);
        $this->modifierVariante(fn (VarianteCv $v) => $v->remplacerContenu($contenu, 'français', new \DateTimeImmutable('2026-12-27 10:00:00')));

        $page = $this->ouvrir('cv');

        self::assertCount(0, $page->filter('.feuille script'));
        self::assertStringContainsString(self::SCRIPT_ECHAPPE, $this->contenu());
        self::assertStringNotContainsString(self::SCRIPT, $this->contenu());
    }

    public function testLeChevronDUneVarianteRevientAPostulerAvecSonMetier(): void
    {
        $attendu = '/offres/'.$this->offre->getId().'/postuler?metier='.$this->metier->getId();

        foreach (['cv', 'lettre'] as $page) {
            self::assertSame($attendu, $this->ouvrir($page)->filter('a[data-retour]')->attr('href'), $page);
        }
    }

    public function testLeChevronDuCvDeBaseRevientALaBibliotheque(): void
    {
        self::assertSame('/bibliotheque', $this->ouvrir('base')->filter('a[data-retour]')->attr('href'));
    }

    public function testLeTelechargementPointeVersLePdfAvecDownload(): void
    {
        $attendus = [
            'base' => $this->adresseBase().'.pdf',
            'cv' => $this->adresseCv().'.pdf',
            'lettre' => $this->adresseLettre().'.pdf',
        ];
        foreach ($attendus as $page => $pdf) {
            $lien = $this->ouvrir($page)->filter('a[download]');

            self::assertCount(1, $lien, $page);
            self::assertSame($pdf, $lien->attr('href'), $page);
        }
    }

    #[DataProvider('pagesDeRelecture')]
    public function testLeBoutonPartagerEstCacheDansLeHtml(string $page): void
    {
        $bouton = $this->ouvrir($page)->filterXPath('//button[normalize-space(.)="Partager"]');

        self::assertCount(1, $bouton);
        self::assertNotNull($bouton->getNode(0)->attributes->getNamedItem('hidden'), 'affiché seulement si le navigateur sait partager');
    }

    public function testLaPageRepondMemeSiLePdfDeLaVarianteManque(): void
    {
        $this->modifierVariante(fn (VarianteCv $v) => $v->definirFichiers('cv/absent/CV_Absent.pdf', 'cv/absent/LM_Absent.pdf'));

        foreach (['cv', 'lettre'] as $page) {
            $this->ouvrir($page);

            self::assertResponseIsSuccessful();
        }
    }

    public function testLaPageDuCvDeBaseRepondMemeSiSonPdfManque(): void
    {
        $metier = $this->em()->find(Metier::class, $this->metier->getId());
        $metier->definirBase($metier->getContenu(), 'cv/absent/base/CV_Absent.pdf', new \DateTimeImmutable('2026-12-27 10:00:00'));
        $this->em()->flush();

        $this->ouvrir('base');

        self::assertResponseIsSuccessful();
    }

    public function testUnMetierSansCvDeBaseDonne404(): void
    {
        $sans = new Metier('Chef de projet', 'chef-de-projet', new \DateTimeImmutable('2026-12-27 10:00:00'));
        $this->em()->persist($sans);
        $this->em()->flush();

        $this->client->request('GET', '/bibliotheque/metier/'.$sans->getId().'/cv');

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('adressesInconnues')]
    public function testUnIdentifiantInconnuDonne404(string $adresse): void
    {
        $this->client->request('GET', $adresse);

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function adressesInconnues(): iterable
    {
        yield 'CV de base' => ['/bibliotheque/metier/999999/cv'];
        yield 'CV adapté' => ['/bibliotheque/variante/999999/cv'];
        yield 'lettre' => ['/bibliotheque/variante/999999/lettre'];
    }
}
