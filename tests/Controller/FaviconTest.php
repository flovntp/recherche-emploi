<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\NavigateurTestCase;

/** Toutes les pages déclarent l'icône PNG puis le favicon SVG, et ces fichiers existent et sont valides. */
final class FaviconTest extends NavigateurTestCase
{
    private const HREFS = ['/icones/icone-192.png', '/icones/favicon.svg'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    public function testLaPageDeclareLesDeuxIconesQuiExistentEtLeSvgEstValide(): void
    {
        $page = $this->client->request('GET', '/suivi');

        self::assertResponseIsSuccessful();
        $hrefs = $page->filter('head link[rel="icon"]')->each(
            static fn ($lien): ?string => $lien->attr('href'),
        );
        self::assertSame(self::HREFS, $hrefs);

        $public = dirname(__DIR__, 2).'/public';
        foreach ($hrefs as $href) {
            self::assertFileExists($public.$href);
        }

        $svg = new \DOMDocument();
        self::assertTrue($svg->loadXML((string) file_get_contents($public.'/icones/favicon.svg')));
        self::assertSame('svg', $svg->documentElement?->nodeName);
    }
}
