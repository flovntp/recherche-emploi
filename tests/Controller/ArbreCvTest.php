<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Écran /bibliotheque : par métier, le CV de base (racine) puis ses variantes (branches). */
final class ArbreCvTest extends NavigateurTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    public function testLeMetierAffichePlusieursVariantesSousSaRacine(): void
    {
        $metier = $this->metierPret('Développeur PHP');
        $acme = $this->offre('Développeur PHP', 'Acme', '1', 'https://exemple.test/annonce/1');
        $globex = $this->offre('Lead PHP', 'Globex', '2', 'https://exemple.test/annonce/2');
        $this->varianteGeneree($metier, $acme);
        $this->varianteGeneree($metier, $globex);
        $metierId = $metier->getId();
        $acmeId = $acme->getId();
        $globexId = $globex->getId();

        $arbre = $this->arbres()->first();

        self::assertResponseIsSuccessful();
        self::assertSame('Développeur PHP', $this->texte($arbre->filter('.arbre-racine h2')));
        self::assertCount(4, $arbre->filter('.arbre-racine .cv-actions a'), 'PDF, son téléchargement, Modifier, Régénérer');
        $this->verifierRacine($arbre, $metierId);
        self::assertSame('2 variantes', $this->texte($arbre->filter('details.arbre-variantes[open] > summary')));
        $branches = $arbre->filter('ul.arbre-branches > li');
        self::assertCount(2, $branches);
        $this->verifierBranche($this->branche($branches, 'Acme'), 'Acme', 'Développeur PHP', $acmeId, $metierId, 'https://exemple.test/annonce/1');
        $this->verifierBranche($this->branche($branches, 'Globex'), 'Globex', 'Lead PHP', $globexId, $metierId, 'https://exemple.test/annonce/2');
    }

    public function testUneVarianteUniqueSeDitAuSingulier(): void
    {
        $metier = $this->metierPret();
        $this->varianteGeneree($metier, $this->offre());

        $arbre = $this->arbres()->first();

        self::assertSame('1 variante', $this->texte($arbre->filter('details.arbre-variantes > summary')));
    }

    public function testUnMetierSansVarianteAfficheLeMessageVideEtAucuneBranche(): void
    {
        $this->metierPret('Architecte IA');

        $arbre = $this->arbres()->first();

        self::assertSame('Architecte IA', $this->texte($arbre->filter('.arbre-racine h2')));
        self::assertCount(1, $arbre->filter('p.arbre-vide'));
        self::assertCount(0, $arbre->filter('details'));
        self::assertCount(0, $arbre->filter('ul.arbre-branches'));
    }

    public function testChaqueVarianteEstSousSonMetierEtPasSousUnAutre(): void
    {
        $php = $this->metierPret('Développeur PHP');
        $ia = $this->metierPret('Architecte IA');
        $this->varianteGeneree($php, $this->offre('Développeur PHP', 'Acme', '1'));
        $this->varianteGeneree($ia, $this->offre('Architecte IA', 'Globex', '2'));

        $arbres = $this->arbres();

        self::assertCount(2, $arbres);
        $parMetier = $this->arbresParMetier($arbres);
        self::assertSame(['Globex'], $this->entreprises($parMetier['Architecte IA']));
        self::assertSame(['Acme'], $this->entreprises($parMetier['Développeur PHP']));
    }

    public function testUneOffreSansUrlNAPasDeLienAnnonce(): void
    {
        $metier = $this->metierPret();
        $this->varianteGeneree($metier, $this->offre('Développeur PHP', 'Acme', '1', null));

        $branche = $this->arbres()->first()->filter('ul.arbre-branches > li')->first();

        self::assertCount(0, $this->lien($branche, 'Annonce'));
        self::assertCount(1, $this->lien($branche, 'Lettre'));
    }

    private function arbres(): Crawler
    {
        return $this->client->request('GET', '/bibliotheque')->filter('section.arbre-cv');
    }

    private function verifierRacine(Crawler $arbre, ?int $metierId): void
    {
        $racine = $arbre->filter('.arbre-racine');
        $pdf = $this->lien($racine, 'PDF');
        self::assertCount(1, $pdf);
        self::assertNull($pdf->attr('download'), 'le lien PDF ouvre la relecture');
        self::assertSame('/bibliotheque/metier/'.$metierId.'/cv', $pdf->attr('href'));
        $this->verifierTelechargements($racine, ['/bibliotheque/metier/'.$metierId.'/cv.pdf']);
        self::assertCount(1, $this->lien($racine, 'Modifier'));
        self::assertCount(1, $this->lien($racine, 'Régénérer'));
    }

    private function verifierBranche(Crawler $branche, string $entreprise, string $intitule, ?int $offreId, ?int $metierId, string $url): void
    {
        $titre = $branche->filter('a.cv-titre');
        self::assertSame($entreprise, $this->texte($titre));
        self::assertSame(\sprintf('/offres/%d/postuler?metier=%d', $offreId, $metierId), $titre->attr('href'));
        self::assertSame($intitule, $this->texte($branche->filter('.cv-intitule')));
        $varianteId = $this->varianteDe($branche);
        foreach (['CV' => 'cv', 'Lettre' => 'lettre'] as $texte => $document) {
            $lien = $this->lien($branche, $texte);
            self::assertCount(1, $lien, $texte);
            self::assertNull($lien->attr('download'), $texte.' ouvre la relecture');
            self::assertSame('/bibliotheque/variante/'.$varianteId.'/'.$document, $lien->attr('href'));
        }
        $this->verifierTelechargements($branche, ['/bibliotheque/variante/'.$varianteId.'/cv.pdf', '/bibliotheque/variante/'.$varianteId.'/lettre.pdf']);
        $annonce = $this->lien($branche, 'Annonce');
        self::assertSame($url, $annonce->attr('href'));
        self::assertSame('_blank', $annonce->attr('target'));
        self::assertSame('noopener noreferrer', $annonce->attr('rel'));
    }

    /** Les liens à icône seule (avec download et un title « Télécharger… ») de cette zone, dans l'ordre, vers ces PDF. @param list<string> $hrefs */
    private function verifierTelechargements(Crawler $zone, array $hrefs): void
    {
        $liens = $zone->filter('.cv-actions a[download]');
        self::assertSame($hrefs, $liens->each(static fn (Crawler $a): ?string => $a->attr('href')));
        foreach ($liens as $i => $noeud) {
            self::assertStringStartsWith('Télécharger', (string) $liens->eq($i)->attr('title'));
        }
    }

    /** L'identifiant de la variante, lu dans le lien « CV » de sa branche. */
    private function varianteDe(Crawler $branche): int
    {
        self::assertSame(1, preg_match('#/bibliotheque/variante/(\d+)/cv$#', (string) $this->lien($branche, 'CV')->attr('href'), $m));

        return (int) $m[1];
    }

    /** La branche de cette entreprise, quel que soit l'ordre d'affichage (la plus récente d'abord). */
    private function branche(Crawler $branches, string $entreprise): Crawler
    {
        return $branches->reduce(fn (Crawler $li): bool => $this->texte($li->filter('a.cv-titre')) === $entreprise);
    }

    /** Le lien d'actions dont le texte est exactement celui-ci. */
    private function lien(Crawler $zone, string $texte): Crawler
    {
        return $zone->filter('.cv-actions a')->reduce(fn (Crawler $a): bool => $this->texte($a) === $texte);
    }

    private function texte(Crawler $noeud): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', $noeud->text())));
    }

    /** @return array<string, Crawler> */
    private function arbresParMetier(Crawler $arbres): array
    {
        $resultat = [];
        foreach ($arbres as $i => $noeud) {
            $arbre = $arbres->eq($i);
            $resultat[$this->texte($arbre->filter('.arbre-racine h2'))] = $arbre;
        }

        return $resultat;
    }

    /** @return list<string> */
    private function entreprises(Crawler $arbre): array
    {
        return $arbre->filter('ul.arbre-branches a.cv-titre')->each(fn (Crawler $a): string => $this->texte($a));
    }
}
