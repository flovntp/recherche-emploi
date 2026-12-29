<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\ExportCsvSuivi;
use App\Candidature\StatutCandidature;
use App\Offre\Offre;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Liste du suivi, et page d'une candidature : la carte de l'offre, les champs verrouillés, le bouton Postuler. */
final class SuiviCarteTest extends NavigateurTestCase
{
    private const CHAMPS_VERROUILLES = ['entreprise', 'intitule', 'lien', 'source', 'localisation'];

    private function page(Candidature $candidature): Crawler
    {
        return $this->client->request('GET', '/suivi/'.$candidature->getId());
    }

    private function candidatureAvecOffre(StatutCandidature $statut = StatutCandidature::AEnvoyer, bool $avecVariante = false): Candidature
    {
        $offre = $this->offre();
        $variante = null;
        if ($avecVariante) {
            $this->profilCamille();
            $this->reponsesIa([BibliothequeCvTest::reponseBase(), BibliothequeCvTest::reponseVariante()]);
            $variante = $this->variante($this->metierAvecCv(), $offre);
        }

        return $this->candidature($offre, $statut, $variante);
    }

    /** Nombre de boutons ou liens dont le texte est exactement celui-ci. */
    private function boutons(Crawler $page, string $texte): int
    {
        return $page->filterXPath(sprintf('//*[self::a or self::button or self::span][normalize-space(.)="%s"]', $texte))->count();
    }

    /** Envoie le formulaire de la candidature en y ajoutant ces champs, même s'il ne les propose pas. @param array<string, mixed> $champs */
    private function envoyerDeForce(Candidature $candidature, array $champs): void
    {
        $formulaire = $this->page($candidature)->filter('textarea[name$="[notes]"]')->closest('form')->form();
        $valeurs = array_replace_recursive($formulaire->getPhpValues(), ['candidature' => $champs]);
        $this->client->request('POST', '/suivi/'.$candidature->getId(), $valeurs);
    }

    private function relire(Candidature $candidature): Candidature
    {
        $this->em()->clear();

        return $this->em()->find(Candidature::class, $candidature->getId());
    }

    public function testLaListeMetUnLienVersLaCandidatureParLigne(): void
    {
        $premiere = $this->candidature(null, entreprise: 'Acme', intitule: 'Développeur PHP');
        $seconde = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');

        $page = $this->client->request('GET', '/suivi');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $page->filter('tbody tr'));
        foreach ([$premiere, $seconde] as $candidature) {
            self::assertGreaterThanOrEqual(1, $page->filter('tbody a[href="/suivi/'.$candidature->getId().'"]')->count());
        }
    }

    public function testLeLienAnnonceDeLaListeResteDistinctDeLaPageDeLaCandidature(): void
    {
        $candidature = $this->candidature(null);

        $page = $this->client->request('GET', '/suivi');

        $annonce = $page->filter('tbody td[data-label="Lien"] a');
        self::assertSame('annonce', trim($annonce->text()));
        self::assertSame('https://exemple.test/annonce/1', $annonce->attr('href'));
        self::assertNotSame('/suivi/'.$candidature->getId(), $annonce->attr('href'));
    }

    public function testLaListeGardeSesColonnes(): void
    {
        $this->candidature(null);

        $page = $this->client->request('GET', '/suivi');

        self::assertSame(
            ['Entreprise', 'Statut', 'Concordance', 'Relance prévue', 'Date d\'entretien', 'Date d\'envoi', 'Lien', 'Source', 'Contact', 'Localisation', 'Rémunération', 'Version du CV'],
            $page->filter('thead th')->each(static fn (Crawler $th): string => trim($th->text())),
        );
    }

    public function testLExportCsvResteInchange(): void
    {
        $candidature = $this->candidature(null);

        $this->client->request('GET', '/suivi/export.csv');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/csv', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame(ExportCsvSuivi::contenu([$candidature]), $this->contenu());
    }

    public function testUneCandidatureAvecOffreMontreLaCarteDeLOffre(): void
    {
        $candidature = $this->candidatureAvecOffre();
        $id = (int) $candidature->getOffre()->getId();

        $page = $this->page($candidature);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#offre-'.$id));
        self::assertCount(1, $page->filter('#offre-'.$id.' form[action="/offres/'.$id.'/concordance"]'), 'le calcul de la concordance');
        self::assertCount(1, $page->filter('#offre-'.$id.' #favori-'.$id), 'le cœur des favoris');
        self::assertStringContainsString('Voir l\'annonce', $page->filter('#offre-'.$id)->text());
        self::assertSame('https://exemple.test/annonce/1', $page->filter('#offre-'.$id.' a[href^="https://exemple.test"]')->first()->attr('href'));
    }

    public function testLaCarteDuSuiviProposePostulerSansEcarter(): void
    {
        $candidature = $this->candidatureAvecOffre();
        $id = (int) $candidature->getOffre()->getId();

        $page = $this->page($candidature);

        $postuler = $page->filter('#offre-'.$id.' a[href="/offres/'.$id.'/postuler"]');
        self::assertCount(1, $postuler);
        self::assertSame('postuler-'.$id, $postuler->attr('data-turbo-frame'));
        self::assertCount(0, $page->filter('form[action$="/ecarter"], form[action$="/retablir"]'));
        self::assertSame(0, $this->boutons($page, 'Écarter'));
    }

    public function testLaPageDeLaCandidatureGardeStatutEtDates(): void
    {
        $candidature = $this->candidatureAvecOffre();

        $page = $this->page($candidature);

        self::assertCount(1, $page->filter('select[name$="[statut]"]'));
        foreach (['dateEnvoi', 'relancePrevue', 'dateEntretien', 'contact', 'remunerationMensuelle', 'notes'] as $champ) {
            self::assertCount(1, $page->filter('[name$="['.$champ.']"]'), $champ);
        }
    }

    public function testLeFormulaireDUneCandidatureAvecOffreNAPasLesChampsVerrouilles(): void
    {
        $candidature = $this->candidatureAvecOffre();

        $page = $this->page($candidature);

        foreach (self::CHAMPS_VERROUILLES as $champ) {
            self::assertCount(0, $page->filter('[name$="['.$champ.']"]'), $champ);
        }
    }

    public function testDesChampsVerrouillesEnvoyesDeForceSontIgnoresEtLesAutresEnregistres(): void
    {
        $candidature = $this->candidatureAvecOffre();

        $this->envoyerDeForce($candidature, [
            'entreprise' => 'Pirate SA', 'intitule' => 'Autre poste', 'lien' => 'https://pirate.example/', 'source' => 'Pirate', 'localisation' => 'Ailleurs',
            'statut' => StatutCandidature::Contactee->value, 'notes' => 'Appel prévu mardi.',
        ]);

        self::assertNotSame(422, $this->client->getResponse()->getStatusCode());
        self::assertResponseRedirects();
        $relue = $this->relire($candidature);
        self::assertSame(['Acme', 'Développeur PHP', 'https://exemple.test/annonce/1', 'Jobicy', 'Télétravail'], [$relue->getEntreprise(), $relue->getIntitule(), $relue->getLien(), $relue->getSource(), $relue->getLocalisation()]);
        self::assertSame(StatutCandidature::Contactee, $relue->getStatut());
        self::assertSame('Appel prévu mardi.', $relue->getNotes());
    }

    public function testUneValeurVerrouilleeInvalideEnBaseNEmpecheNiLEnregistrementNiLaValeur(): void
    {
        $candidature = $this->candidatureAvecOffre();
        $donnees = DonneesCandidature::depuis($candidature);
        $donnees->lien = 'ceci n\'est pas une adresse';
        $donnees->entreprise = str_repeat('A', 250);
        $candidature->decrire($donnees);
        $this->em()->flush();

        $this->envoyerDeForce($candidature, ['notes' => 'Relancer vendredi.']);

        self::assertResponseRedirects();
        $relue = $this->relire($candidature);
        self::assertSame('Relancer vendredi.', $relue->getNotes());
        self::assertSame('ceci n\'est pas une adresse', $relue->getLien());
        self::assertSame(250, mb_strlen($relue->getEntreprise()));
    }

    public function testUneCandidatureAjouteeAMainEstEntierementModifiable(): void
    {
        $candidature = $this->candidature(null);

        $page = $this->page($candidature);

        self::assertResponseIsSuccessful();
        foreach (self::CHAMPS_VERROUILLES as $champ) {
            self::assertCount(1, $page->filter('[name$="['.$champ.']"]'), $champ);
        }
        $this->envoyerDeForce($candidature, ['entreprise' => 'Globex', 'intitule' => 'Architecte IA', 'lien' => 'https://exemple.test/autre', 'source' => 'Réseau', 'localisation' => 'Lyon']);
        $relue = $this->relire($candidature);
        self::assertSame(['Globex', 'Architecte IA', 'https://exemple.test/autre', 'Réseau', 'Lyon'], [$relue->getEntreprise(), $relue->getIntitule(), $relue->getLien(), $relue->getSource(), $relue->getLocalisation()]);
    }

    public function testUneCandidatureSansOffreNAPasDeCarteNiDePostuler(): void
    {
        $page = $this->page($this->candidature(null));

        self::assertCount(0, $page->filter('article.offre'));
        self::assertCount(0, $page->filter('form[action$="/concordance"]'));
        self::assertSame(0, $this->boutons($page, 'Postuler'));
    }

    public function testQuandLOffreEstSupprimeeLaCandidatureRedevientEntierementModifiable(): void
    {
        $candidature = $this->candidatureAvecOffre();
        $this->em()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->em()->remove($this->em()->find(Offre::class, $candidature->getOffre()->getId()));
        $this->em()->flush();
        $this->em()->clear(); // la candidature est relue : sans offre

        $page = $this->page($candidature);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('article.offre'));
        self::assertSame(0, $this->boutons($page, 'Postuler'));
        foreach (self::CHAMPS_VERROUILLES as $champ) {
            self::assertCount(1, $page->filter('[name$="['.$champ.']"]'), $champ);
        }
    }

    public function testUneCandidatureAEnvoyerProposePostuler(): void
    {
        $page = $this->page($this->candidatureAvecOffre());

        self::assertSame(1, $this->boutons($page, 'Postuler'));
    }

    public function testUneCandidatureEnvoyeeAvecVarianteProposeDeRevoirLaCandidature(): void
    {
        $page = $this->page($this->candidatureAvecOffre(StatutCandidature::Envoyee, avecVariante: true));

        self::assertSame(1, $page->filterXPath('//a[contains(normalize-space(.), "Revoir la candidature")]')->count());
        self::assertSame(0, $this->boutons($page, 'Postuler'));
    }

    public function testUneCandidatureEnvoyeeAvecVarianteSeRevoitMemeSiLOffreEstExpiree(): void
    {
        $candidature = $this->candidatureAvecOffre(StatutCandidature::Envoyee, avecVariante: true);
        $this->em()->find(Offre::class, $candidature->getOffre()->getId())->setExpiree(true);
        $this->em()->flush();

        $page = $this->page($candidature);

        self::assertSame(1, $page->filterXPath('//a[contains(normalize-space(.), "Revoir la candidature")]')->count());
        self::assertSame(0, $this->boutons($page, 'Postuler'));
    }

    public function testUneCandidatureEnvoyeeSansVarianteNeProposeNiPostulerNiRevoir(): void
    {
        $page = $this->page($this->candidatureAvecOffre(StatutCandidature::Envoyee));

        self::assertSame(0, $page->filterXPath('//*[contains(normalize-space(.), "Revoir la candidature")][self::a or self::button]')->count());
        self::assertSame(0, $this->boutons($page, 'Postuler'));
    }
}
