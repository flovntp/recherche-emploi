<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Le champ « Lien de l'annonce » porte un bouton qui ouvre le lien dans un nouvel onglet, seulement s'il est en http(s). */
final class ChampLienAnnonceTest extends NavigateurTestCase
{
    private const LIEN = 'https://exemple.test/annonce/acme';
    private const CHAMP = 'input[name="candidature[lien]"]';
    private const BOUTON = 'div.champ-lien[data-controller="ouvrir-lien"] a[data-ouvrir-lien-target="lien"]';

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    /** Une candidature d'Acme sans offre, avec ce lien enregistré ; renvoie son identifiant. */
    private function candidatureAvecLien(string $lien): int
    {
        $candidature = $this->candidature(null);
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->lien = $lien;
        $candidature->decrire($donnees);
        $this->em()->flush();

        return (int) $candidature->getId();
    }

    private function bouton(Crawler $page): Crawler
    {
        $bouton = $page->filter(self::BOUTON);
        self::assertCount(1, $bouton);

        return $bouton;
    }

    private function assertBoutonCache(Crawler $bouton): void
    {
        self::assertNotNull($bouton->getNode(0)->attributes->getNamedItem('hidden'));
        self::assertNull($bouton->getNode(0)->attributes->getNamedItem('href'));
    }

    public function testUnLienHttpsDonneUnBoutonVisibleVersLeMemeLien(): void
    {
        $id = $this->candidatureAvecLien(self::LIEN);

        $page = $this->client->request('GET', '/suivi/'.$id);

        self::assertResponseIsSuccessful();
        $bouton = $this->bouton($page);
        self::assertSame(self::LIEN, $bouton->attr('href'));
        self::assertSame('_blank', $bouton->attr('target'));
        self::assertSame('noopener noreferrer', $bouton->attr('rel'));
        self::assertSame('Ouvrir le lien dans un nouvel onglet', $bouton->attr('aria-label'));
        self::assertNull($bouton->getNode(0)->attributes->getNamedItem('hidden'));
        $champ = $page->filter('div.champ-lien '.self::CHAMP);
        self::assertSame(self::LIEN, $champ->attr('value'));
        self::assertSame('champ', $champ->attr('data-ouvrir-lien-target'));
        self::assertSame('input->ouvrir-lien#actualiser', $champ->attr('data-action'));
    }

    public function testUnLienEnregistreQuiNEstPasHttpGardeLeBoutonCacheSansHref(): void
    {
        $id = $this->candidatureAvecLien('javascript:alert(1)');

        $page = $this->client->request('GET', '/suivi/'.$id);

        self::assertResponseIsSuccessful();
        $this->assertBoutonCache($this->bouton($page));
    }

    public function testLeFormulaireDAjoutVideGardeLeBoutonCacheSansHref(): void
    {
        $page = $this->client->request('GET', '/suivi/ajouter');

        self::assertResponseIsSuccessful();
        $this->assertBoutonCache($this->bouton($page));
        self::assertSame('', (string) $page->filter(self::CHAMP)->attr('value'));
    }

    public function testLeFormulaireDeLaCandidatureEnregistreUnNouveauLienHttps(): void
    {
        $id = $this->candidatureAvecLien('javascript:alert(1)');
        $formulaire = $this->client->request('GET', '/suivi/'.$id)->filter(self::CHAMP)->closest('form')->form();

        $this->client->submit($formulaire, ['candidature[lien]' => self::LIEN]);

        self::assertResponseRedirects('/suivi/'.$id);
        $this->em()->clear();
        self::assertSame(self::LIEN, $this->em()->find(Candidature::class, $id)->getLien());
    }
}
