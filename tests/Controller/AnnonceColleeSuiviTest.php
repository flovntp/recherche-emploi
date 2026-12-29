<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\StatutCandidature;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\PropositionEcriture;
use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Une offre collée dans la discussion ou sur la page du suivi : la candidature gagne « Postuler » et « Voir l'annonce ». */
final class AnnonceColleeSuiviTest extends NavigateurTestCase
{
    private const LIEN = 'https://www.linkedin.com/jobs/view/1234567890';
    private const ANNONCE = "Acme recrute un architecte IA.\nVous pilotez des projets d'IA générative pour des clients fictifs.";
    private const BOUTON_AJOUT = 'Ajouter l\'annonce et postuler';

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    private function page(int $id): Crawler
    {
        return $this->client->request('GET', '/suivi/'.$id);
    }

    private function relire(int $id): Candidature
    {
        $this->em()->clear();

        return $this->em()->find(Candidature::class, $id);
    }

    private function nombreOffres(): int
    {
        $this->em()->clear();

        return $this->em()->getRepository(Offre::class)->count([]);
    }

    private function boutons(Crawler $page, string $texte): int
    {
        return $page->filterXPath(sprintf('//*[self::a or self::button][normalize-space(.)="%s"]', $texte))->count();
    }

    private function appliquerProposition(string $reponseOutil): void
    {
        $id = (int) json_decode($reponseOutil, true, 512, \JSON_THROW_ON_ERROR)['proposition_id'];
        $this->em()->clear();
        static::getContainer()->get(AppliqueurPropositions::class)->appliquer($this->em()->find(PropositionEcriture::class, $id));
    }

    private function outil(): OutilsSuiviEcriture
    {
        return static::getContainer()->get(OutilsSuiviEcriture::class);
    }

    /** Envoie le formulaire d'annonce de la page avec ce texte. */
    private function envoyerAnnonce(int $id, string $texte): void
    {
        $formulaire = $this->page($id)->filter('form[action="/suivi/'.$id.'/annonce"]')->form();
        $this->client->submit($formulaire, ['annonce' => $texte]);
    }

    /** Remplit le formulaire d'ajout au suivi et l'envoie. */
    private function ajouterAuSuivi(string $entreprise, string $annonce): void
    {
        $formulaire = $this->client->request('GET', '/suivi/ajouter')->filter('input[name="candidature[entreprise]"]')->closest('form')->form();
        $this->client->submit($formulaire, ['candidature[entreprise]' => $entreprise, 'candidature[intitule]' => 'Architecte IA', 'candidature[lien]' => self::LIEN, 'candidature[annonce]' => $annonce]);
    }

    private function idCandidature(string $entreprise): int
    {
        $this->em()->clear();

        return (int) $this->em()->getRepository(Candidature::class)->findOneBy(['entreprise' => $entreprise])->getId();
    }

    public function testUneOffreColleeDansLaDiscussionOffrePostulerEtVoirLAnnonce(): void
    {
        $reponse = $this->outil()->proposerCandidature(entreprise: 'Acme', poste: 'Architecte IA', lien_offre: self::LIEN, annonce: self::ANNONCE);
        $this->appliquerProposition($reponse);
        $id = $this->idCandidature('Acme');
        $offreId = (int) $this->relire($id)->getOffre()->getId();

        $page = $this->page($id);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#offre-'.$offreId.' a[href="/offres/'.$offreId.'/postuler"]'));
        self::assertSame(self::LIEN, $page->filter('#offre-'.$offreId.' a[href^="https://www.linkedin.com"]')->first()->attr('href'));
        self::assertSame(1, $this->boutons($page, 'Voir l\'annonce'), 'sans parenthèses, et un seul');
        self::assertCount(0, $page->filter('textarea[name="annonce"]'));
        $this->client->request('GET', '/offres/'.$offreId.'/postuler');
        self::assertResponseStatusCodeSame(200);
    }

    public function testUneCandidatureSansOffreProposeVoirLAnnonceEtLeFormulaireDAnnonce(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $page = $this->page($id);

        self::assertSame('https://exemple.test/annonce/1', $page->filterXPath('//a[normalize-space(.)="Voir l\'annonce"]')->attr('href'));
        self::assertCount(1, $page->filter('form[action="/suivi/'.$id.'/annonce"] textarea[name="annonce"]'));
        self::assertSame(1, $this->boutons($page, self::BOUTON_AJOUT));
        self::assertSame(0, $this->boutons($page, 'Postuler'));
    }

    public function testSansLienHttpLaCandidatureNAPasDeVoirLAnnonce(): void
    {
        $candidature = $this->candidature(null);
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->lien = 'javascript:alert(1)';
        $candidature->decrire($donnees);
        $this->em()->flush();

        $page = $this->page((int) $candidature->getId());

        self::assertSame(0, $this->boutons($page, 'Voir l\'annonce'));
        self::assertSame(1, $this->boutons($page, self::BOUTON_AJOUT), 'coller le texte reste possible');
    }

    public function testUneCandidatureEnvoyeeSansOffreNAPasLeBlocDAnnonce(): void
    {
        $id = (int) $this->candidature(null, StatutCandidature::Envoyee)->getId();

        $page = $this->page($id);

        self::assertCount(0, $page->filter('textarea[name="annonce"]'));
        self::assertSame(0, $this->boutons($page, self::BOUTON_AJOUT));
        self::assertSame(1, $this->boutons($page, 'Voir l\'annonce'), 'le lien reste utile');
    }

    public function testCollerLAnnonceSurLaPageDonnePostuler(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $this->envoyerAnnonce($id, self::ANNONCE);

        self::assertResponseRedirects('/suivi/'.$id);
        $offre = $this->relire($id)->getOffre();
        self::assertTrue($offre->estAjouteeALaMain());
        self::assertSame(self::ANNONCE, $offre->getTexteComplet());
        $page = $this->client->followRedirect();
        self::assertCount(1, $page->filter('a[href="/offres/'.$offre->getId().'/postuler"]'));
        self::assertCount(0, $page->filter('textarea[name="annonce"]'));
    }

    public function testCollerLAnnonceParLaMiseAJourDeLaDiscussionDonnePostuler(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $this->appliquerProposition($this->outil()->proposerMiseAJourCandidature(id: $id, annonce: self::ANNONCE));

        $offreId = (int) $this->relire($id)->getOffre()->getId();
        $page = $this->page($id);
        self::assertCount(1, $page->filter('a[href="/offres/'.$offreId.'/postuler"]'));
    }

    public function testUnTexteVideEstRefuseEtRienNEstModifie(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $this->envoyerAnnonce($id, "  \n ");

        self::assertResponseRedirects('/suivi/'.$id);
        self::assertCount(1, $this->client->followRedirect()->filter('.bandeau.alerte'));
        self::assertNull($this->relire($id)->getOffre());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testUnTexteDePlusDeVingtMilleCaracteresEstRefuseEtRienNEstModifie(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $this->envoyerAnnonce($id, str_repeat('a', 20001));

        self::assertCount(1, $this->client->followRedirect()->filter('.bandeau.alerte'));
        self::assertNull($this->relire($id)->getOffre());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testUneAnnonceDejaSuivieParUneAutreCandidatureEstRefuseeEtRienNEstModifie(): void
    {
        $this->candidature(null, entreprise: 'Acme', intitule: 'Architecte IA');
        $this->envoyerAnnonce($this->idCandidature('Acme'), self::ANNONCE);
        $autre = (int) $this->candidature(null, entreprise: 'Acme', intitule: 'Architecte IA')->getId();
        $avant = $this->nombreOffres();

        $this->envoyerAnnonce($autre, self::ANNONCE);

        self::assertCount(1, $this->client->followRedirect()->filter('.bandeau.alerte'));
        self::assertNull($this->relire($autre)->getOffre());
        self::assertSame($avant, $this->nombreOffres());
    }

    public function testUneCandidatureLieeAUneOffreDeLaVeilleRefuseUneAnnonceCollee(): void
    {
        $offre = $this->offre();
        $id = (int) $this->candidature($offre)->getId();
        $jeton = (string) $this->page($id)->filter('form[action="/suivi/'.$id.'/echange"] input[name="_token"]')->attr('value');
        $avant = $this->relire($id)->getOffre()->getTexteComplet();

        $this->client->request('POST', '/suivi/'.$id.'/annonce', ['_token' => $jeton, 'annonce' => self::ANNONCE]);

        self::assertCount(1, $this->client->followRedirect()->filter('.bandeau.alerte'));
        self::assertSame($avant, $this->relire($id)->getOffre()->getTexteComplet());
        self::assertSame(1, $this->nombreOffres());
    }

    public function testUnJetonInvalideNeModifieRien(): void
    {
        $id = (int) $this->candidature(null)->getId();

        $this->client->request('POST', '/suivi/'.$id.'/annonce', ['_token' => 'faux', 'annonce' => self::ANNONCE]);

        self::assertNull($this->relire($id)->getOffre());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testLAjoutAuSuiviAvecUneAnnonceLieUneOffreAjouteeALaMain(): void
    {
        $this->ajouterAuSuivi('Acme', self::ANNONCE);

        self::assertResponseRedirects();
        $offre = $this->relire($this->idCandidature('Acme'))->getOffre();
        self::assertTrue($offre->estAjouteeALaMain());
        self::assertSame(self::ANNONCE, $offre->getTexteComplet());
    }

    public function testLAjoutAuSuiviSansAnnonceNeCreePasDOffre(): void
    {
        $this->ajouterAuSuivi('Acme', '');

        self::assertResponseRedirects();
        self::assertNull($this->relire($this->idCandidature('Acme'))->getOffre());
    }

    public function testLAjoutAuSuiviDUneOffreDejaSuivieDonne422PasUneErreurServeur(): void
    {
        $this->ajouterAuSuivi('Acme', self::ANNONCE);

        $this->ajouterAuSuivi('Acme', self::ANNONCE);

        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertSame(1, $this->em()->getRepository(Candidature::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(Offre::class)->count([]));
    }
}
