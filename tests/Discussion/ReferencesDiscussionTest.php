<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\HistoriqueDiscussion;
use App\Discussion\RoleMessage;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Les offres et candidatures citées par l'IA avec leur numéro deviennent des liens dans le fil. */
final class ReferencesDiscussionTest extends NavigateurTestCase
{
    private function bulle(string $texte, RoleMessage $role = RoleMessage::Assistant): Crawler
    {
        static::getContainer()->get(HistoriqueDiscussion::class)->ajouter($role, $texte);

        return $this->client->request('GET', '/discussion')->filter('.disc-fil .bulle')->last();
    }

    public function testUneOffreEtUneCandidatureCiteesDeviennentDesLiens(): void
    {
        $offre = $this->offre()->getId();
        $candidature = $this->candidature(entreprise: 'Globex')->getId();

        $bulle = $this->bulle(sprintf('**Candidature n°%d**, liée à l\'offre n° %d (suivi n°%1$d).', $candidature, $offre));

        self::assertSame(
            ['/suivi/'.$candidature, '/offres/'.$offre, '/suivi/'.$candidature],
            $bulle->filter('a[data-turbo-frame="_top"]')->each(static fn (Crawler $lien): string => (string) $lien->attr('href')),
        );
        self::assertStringContainsString(sprintf('Candidature n°%d, liée à l\'offre n° %d (suivi n°%1$d).', $candidature, $offre), $bulle->text(null, false), 'les étoiles du gras ne sont plus affichées');
        self::assertStringNotContainsString('**', $bulle->text(null, false));
    }

    public function testUnNumeroInconnuOuTropLongResteDuTexte(): void
    {
        $bulle = $this->bulle('L\'offre n°987654 et l\'offre n°12345678901 n\'existent pas.');

        self::assertCount(0, $bulle->filter('a'));
        self::assertStringContainsString('offre n°987654 et l\'offre n°12345678901', $bulle->text(null, false));
    }

    public function testLeTexteAutourDUnLienResteEchappe(): void
    {
        $offre = $this->offre()->getId();

        $bulle = $this->bulle('<b>gras</b> offre n°'.$offre.' <script>x</script>');

        self::assertCount(1, $bulle->filter('a'));
        self::assertCount(0, $bulle->filter('b, script'));
        self::assertStringContainsString('<script>x</script>', $bulle->text(null, false));
    }

    public function testUnMessageDeLUtilisateurNAPasDeLien(): void
    {
        $bulle = $this->bulle('Et l\'offre n°'.$this->offre()->getId().' ?', RoleMessage::Utilisateur);

        self::assertCount(0, $bulle->filter('a'));
    }
}
