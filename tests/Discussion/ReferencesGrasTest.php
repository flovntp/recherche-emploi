<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\HistoriqueDiscussion;
use App\Discussion\RoleMessage;
use App\Tests\Support\NavigateurTestCase;
use App\Twig\ReferencesExtension;
use Symfony\Component\DomCrawler\Crawler;

/** Le filtre |references et le fil : « **texte** » devient du gras sans les étoiles ; un lien dans du gras reste un lien ; le reste est échappé. */
final class ReferencesGrasTest extends NavigateurTestCase
{
    /** @return list<array{texte: string, gras: bool, route: ?string}> */
    private function morceaux(string $texte): array
    {
        return array_map(
            static fn (array $m): array => ['texte' => $m['texte'], 'gras' => $m['gras'], 'route' => $m['route']],
            (new ReferencesExtension($this->em()))->morceaux($texte),
        );
    }

    private function bulle(string $texte, RoleMessage $role = RoleMessage::Assistant): Crawler
    {
        static::getContainer()->get(HistoriqueDiscussion::class)->ajouter($role, $texte);

        return $this->client->request('GET', '/discussion')->filter('.disc-fil .bulle')->last();
    }

    public function testUnTexteEntreDoublesEtoilesDevientUnMorceauGrasSansLesEtoiles(): void
    {
        self::assertSame([
            ['texte' => 'Voici ', 'gras' => false, 'route' => null],
            ['texte' => 'ma proposition', 'gras' => true, 'route' => null],
            ['texte' => ' pour Acme.', 'gras' => false, 'route' => null],
        ], $this->morceaux('Voici **ma proposition** pour Acme.'));
    }

    public function testPlusieursPassagesGrasSurLaMemeLigne(): void
    {
        $gras = array_column(array_filter($this->morceaux('**Un** puis **deux** enfin trois'), static fn (array $m): bool => $m['gras']), 'texte');

        self::assertSame(['Un', 'deux'], array_values($gras));
    }

    public function testUnTexteSansEtoileNAPasDeGras(): void
    {
        self::assertSame([['texte' => 'Bonjour Camille.', 'gras' => false, 'route' => null]], $this->morceaux('Bonjour Camille.'));
    }

    public function testUnLienDansLeGrasResteUnLienEtLeGrasLeSuit(): void
    {
        $offre = $this->offre()->getId();

        $morceaux = $this->morceaux('Voir **l\'offre n°'.$offre.' chez Acme** maintenant.');

        self::assertSame(['Voir ', 'l\'', 'offre n°'.$offre, ' chez Acme', ' maintenant.'], array_column($morceaux, 'texte'));
        self::assertSame([false, true, true, true, false], array_column($morceaux, 'gras'));
        self::assertSame([null, null, 'offre', null, null], array_column($morceaux, 'route'));
    }

    public function testDesEtoilesNonFermeesRestentDuTexte(): void
    {
        foreach (['Un **gras jamais fermé', 'Reste ** seul', '2 ** 3 ** 4', "**sur une ligne\nsuite** non fermée"] as $texte) {
            $morceaux = $this->morceaux($texte);

            self::assertSame($texte, implode('', array_column($morceaux, 'texte')), $texte);
            self::assertNotContains(true, array_column($morceaux, 'gras'), $texte);
        }
    }

    public function testDansLeFilLeGrasEstUneBaliseStrongSansEtoiles(): void
    {
        $bulle = $this->bulle('Voici **ma proposition** pour Acme.');

        self::assertSame('ma proposition', $bulle->filter('strong')->text());
        self::assertStringNotContainsString('*', $bulle->text(null, false));
    }

    public function testLeHtmlDansLeGrasEstEchappe(): void
    {
        $bulle = $this->bulle('**<img src=x onerror=alert(1)> et <script>alert(2)</script>**');

        self::assertCount(0, $bulle->filter('img, script'));
        self::assertStringContainsString('<img src=x onerror=alert(1)>', $bulle->filter('strong')->text(null, false));
    }

    public function testUnLienDansLeGrasDuFilResteUnLienDansLaBaliseStrong(): void
    {
        $offre = $this->offre()->getId();

        $bulle = $this->bulle('**Offre n°'.$offre.'** à relire.');

        self::assertCount(1, $bulle->filter('strong a[href="/offres/'.$offre.'"]'));
    }

    public function testUnMessageDeLUtilisateurGardeSesEtoiles(): void
    {
        $bulle = $this->bulle('Mon **texte** à moi', RoleMessage::Utilisateur);

        self::assertCount(0, $bulle->filter('strong'));
        self::assertStringContainsString('**texte**', $bulle->text(null, false));
    }
}
