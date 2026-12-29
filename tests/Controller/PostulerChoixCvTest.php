<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Dans « Postuler », sans métier reconnu la liste invite à choisir un CV au lieu d'en montrer un par défaut. */
final class PostulerChoixCvTest extends NavigateurTestCase
{
    private const BOUTON = 'Générer le CV adapté et la lettre';

    private Offre $offre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('AI Software Engineer');
    }

    private function page(?int $metier = null): Crawler
    {
        $suite = null === $metier ? '' : '?metier='.$metier;

        return $this->client->request('GET', '/offres/'.$this->offre->getId().'/postuler'.$suite);
    }

    private function bouton(Crawler $page): Crawler
    {
        $bouton = $page->filterXPath(sprintf('//button[normalize-space(.)="%s"]', self::BOUTON));
        self::assertCount(1, $bouton);

        return $bouton;
    }

    private function estDesactive(Crawler $element): bool
    {
        return null !== $element->getNode(0)->attributes->getNamedItem('disabled');
    }

    public function testSansMetierReconnuLaListeInviteAChoisirUnCvEtLeBoutonResteGrise(): void
    {
        $this->metierPret('Architecte IA');

        $page = $this->page();

        self::assertResponseIsSuccessful();
        $options = $page->filter('select[name="metier"] option');
        $premiere = $options->first();
        self::assertSame('', $premiere->attr('value'));
        self::assertSame('Choisissez un CV…', trim($premiere->text()));
        self::assertNotNull($premiere->getNode(0)->attributes->getNamedItem('selected'));
        self::assertTrue($this->estDesactive($premiere));
        self::assertCount(1, $page->filter('select[name="metier"] option[selected]'), 'aucun autre CV n\'est marqué choisi');
        self::assertTrue($this->estDesactive($this->bouton($page)));
    }

    public function testAvecUnMetierDemandeLInvitationDisparaitEtLeBoutonEstActif(): void
    {
        $metier = $this->metierPret('Architecte IA');

        $page = $this->page($metier->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('select[name="metier"] option[value=""]'));
        $choisies = $page->filter('select[name="metier"] option[selected]');
        self::assertCount(1, $choisies);
        self::assertSame((string) $metier->getId(), $choisies->attr('value'));
        self::assertFalse($this->estDesactive($this->bouton($page)));
    }
}
