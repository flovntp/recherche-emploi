<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Candidature\Candidature;
use App\Candidature\StatutCandidature;
use App\Ia\ErreurFournisseur;
use App\Offre\Offre;
use App\Profil\Profil;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Postuler dans le cadre de la carte : métier, génération du CV et de la lettre, suivi, erreurs, variante figée. */
final class PostulerCarteTest extends NavigateurTestCase
{
    private Offre $offre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Développeur PHP senior');
    }

    private function adresse(string $suite = ''): string
    {
        return '/offres/'.$this->offre->getId().'/postuler'.$suite;
    }

    private function page(?int $metier = null): Crawler
    {
        return $this->client->request('GET', $this->adresse(null === $metier ? '' : '?metier='.$metier));
    }

    /** @param array<string, string> $champs */
    private function envoyer(string $suite, array $champs, ?string $jeton = null): Crawler
    {
        $jeton ??= $this->jetonPostuler($this->offre);

        return $this->client->request('POST', $this->adresse($suite), $champs + ['_token' => $jeton]);
    }

    private function relire(object $entite): object
    {
        $this->em()->clear();

        return $this->em()->find($entite::class, $entite->getId());
    }

    private function metierSelectionne(Crawler $cadre): ?int
    {
        foreach (['select[name="metier"] option[selected]', 'input[name="metier"][checked]'] as $selecteur) {
            if ($cadre->filter($selecteur)->count() > 0) {
                return (int) $cadre->filter($selecteur)->first()->attr('value');
            }
        }
        $cache = $cadre->filter('input[type="hidden"][name="metier"]');

        return $cache->count() > 0 ? (int) $cache->first()->attr('value') : null;
    }

    private function genererVariante(Metier $metier): VarianteCv
    {
        return $this->varianteGeneree($metier, $this->offre);
    }

    private function figer(VarianteCv $variante): Candidature
    {
        return $this->candidature($this->offre, StatutCandidature::Envoyee, $variante);
    }

    private function nombre(string $classe): int
    {
        return $this->em()->getRepository($classe)->count([]);
    }

    public function testLaCarteDeLaListeContientUnCadrePostulerVideEtUnVraiLien(): void
    {
        $page = $this->client->request('GET', '/offres');

        $cadre = $this->cadre($page, $this->offre);
        self::assertCount(1, $cadre);
        self::assertSame('', trim($cadre->text()));
        $lien = $page->filter('#offre-'.$this->offre->getId().' a[href="'.$this->adresse().'"]');
        self::assertCount(1, $lien);
        self::assertSame('postuler-'.$this->offre->getId(), $lien->attr('data-turbo-frame'));
    }

    public function testLaPageCompleteRemplitLeMemeCadre(): void
    {
        $this->metierPret();

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->cadre($page, $this->offre));
        self::assertGreaterThan(0, $this->cadre($page, $this->offre)->filter('form')->count());
    }

    public function testLeMetierCorrespondantALIntituleEstPreselectionne(): void
    {
        $this->metierPret('Architecte IA');
        $php = $this->metierPret('Développeur PHP');

        $page = $this->page();

        self::assertSame($php->getId(), $this->metierSelectionne($this->cadre($page, $this->offre)));
    }

    public function testLeMetierDemandeDansLAdresseEstSelectionne(): void
    {
        $this->metierPret('Architecte IA');
        $php = $this->metierPret('Développeur PHP');
        $autre = $this->em()->getRepository(Metier::class)->findOneBy(['slug' => 'architecte-ia']);

        $page = $this->page($autre->getId());

        self::assertNotSame($php->getId(), $autre->getId(), 'le métier correspondant à l\'intitulé n\'est pas celui demandé');
        self::assertSame($autre->getId(), $this->metierSelectionne($this->cadre($page, $this->offre)));
    }

    public function testCreerUnMetierGenereSonCvPuisLeSelectionne(): void
    {
        $this->reponsesIa([BibliothequeCvTest::reponseBase()]);

        $this->envoyer('/metier', ['libelle' => 'Architecte IA']);

        $metier = $this->em()->getRepository(Metier::class)->findOneBy(['slug' => 'architecte-ia']);
        self::assertNotNull($metier);
        self::assertTrue($metier->aUnCvDeBase());
        self::assertResponseStatusCodeSame(303);
        self::assertSame($this->adresse('?metier='.$metier->getId()), $this->redirection());
        $page = $this->client->followRedirect();
        self::assertSame($metier->getId(), $this->metierSelectionne($this->cadre($page, $this->offre)));
    }

    public function testUnMetierExistantSansCvEstCompleteParLaGeneration(): void
    {
        $this->reponsesIa([new ErreurFournisseur('Délai dépassé.')]);
        try {
            $this->metierAvecCv('Architecte IA');
        } catch (ErreurFournisseur) {
        }
        $existant = $this->em()->getRepository(Metier::class)->findOneBy(['slug' => 'architecte-ia']);
        self::assertFalse($existant->aUnCvDeBase());
        $this->reponsesIa([BibliothequeCvTest::reponseBase()]);

        $this->envoyer('/metier', ['libelle' => 'architecte  IA']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($this->adresse('?metier='.$existant->getId()), $this->redirection());
        self::assertTrue($this->relire($existant)->aUnCvDeBase());
        self::assertSame(1, $this->nombre(Metier::class));
    }

    public function testUnMetierExistantAvecCvEstSelectionneSansRienEcraser(): void
    {
        $existant = $this->metierPret('Architecte IA');
        $fichier = $existant->getCvFichier();
        $contenu = $existant->getContenu()?->versTableau();
        $appels = count($this->ia->prompts);

        $this->envoyer('/metier', ['libelle' => 'architecte ia']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($this->adresse('?metier='.$existant->getId()), $this->redirection());
        self::assertSame(1, $this->nombre(Metier::class));
        self::assertCount($appels, $this->ia->prompts, 'aucun appel à l\'IA');
        $relu = $this->relire($existant);
        self::assertSame($fichier, $relu->getCvFichier());
        self::assertSame($contenu, $relu->getContenu()?->versTableau());
        $page = $this->client->followRedirect();
        self::assertStringContainsStringIgnoringCase('déjà', $this->cadre($page, $this->offre)->text(), 'on dit que le métier existait');
    }

    public function testUnLibelleDeMetierRefuseDonne422EtResteDansLeFormulaire(): void
    {
        $libelle = str_repeat('A', 201);

        $page = $this->envoyer('/metier', ['libelle' => $libelle]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($libelle, $this->cadre($page, $this->offre)->filter('input[name="libelle"]')->attr('value'));
        self::assertSame(0, $this->nombre(Metier::class));
    }

    public function testGenererRedirigeEtMontreLeMessageLeCvLaLettreEtLesTelechargements(): void
    {
        $metier = $this->metierPret();
        $this->reponsesIa([BibliothequeCvTest::reponseVariante("Madame, Monsieur,\n\nMa lettre fictive.")]);

        $this->envoyer('', ['metier' => (string) $metier->getId(), 'instructions' => '']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($this->adresse('?metier='.$metier->getId()), $this->redirection());
        $page = $this->client->followRedirect();
        $cadre = $this->cadre($page, $this->offre);
        $variante = $this->em()->getRepository(VarianteCv::class)->findOneBy([]);
        self::assertStringContainsString('CV adapté et lettre générés', $cadre->text());
        self::assertSame(1, substr_count($page->filter('body')->text(), 'CV adapté et lettre générés'), 'le message n\'est affiché que dans le cadre');
        self::assertStringContainsString('Ma lettre fictive.', $cadre->filter('textarea[name="lettre"]')->text());
        $this->verifierLiensDesDocuments($cadre, $variante);
    }

    /** Sous le CV et sous la lettre : « Visualiser » (relecture, hors du cadre) et « Télécharger » (le PDF, avec download). */
    private function verifierLiensDesDocuments(Crawler $cadre, VarianteCv $variante): void
    {
        $base = '/bibliotheque/variante/'.$variante->getId();
        foreach (['cv', 'lettre'] as $document) {
            $visualiser = $cadre->filter('a[href="'.$base.'/'.$document.'"]');
            self::assertCount(1, $visualiser, 'visualiser '.$document);
            self::assertSame('Visualiser', trim($visualiser->text()));
            self::assertSame('_top', $visualiser->attr('data-turbo-frame'));
            $telecharger = $cadre->filter('a[href="'.$base.'/'.$document.'.pdf"]');
            self::assertCount(1, $telecharger, 'télécharger '.$document);
            self::assertStringContainsString('Télécharger', $telecharger->text());
            self::assertNotNull($telecharger->attr('download'));
        }
    }

    public function testLeCvAdapteEstReplieAvecVoirPlus(): void
    {
        $metier = $this->metierPret();
        $this->genererVariante($metier);

        $cadre = $this->cadre($this->page($metier->getId()), $this->offre);

        $apercu = $cadre->filter('.apercu-cv');
        self::assertCount(1, $apercu);
        self::assertStringContainsString('texte-replie', (string) $apercu->attr('data-controller'));
        self::assertCount(1, $apercu->filter('button.voir-plus'));
    }

    public function testUneErreurDeLIaDonne502EtGardeLeMetierEtLesInstructions(): void
    {
        $metier = $this->metierPret();
        $this->reponsesIa([new ErreurFournisseur('Délai dépassé.')]);

        $page = $this->envoyer('', ['metier' => (string) $metier->getId(), 'instructions' => 'Insister sur Symfony.']);

        self::assertResponseStatusCodeSame(502);
        $cadre = $this->cadre($page, $this->offre);
        self::assertSame($metier->getId(), $this->metierSelectionne($cadre));
        self::assertSame('Insister sur Symfony.', trim($cadre->filter('textarea[name="instructions"]')->text()));
        self::assertStringContainsString('Délai dépassé.', $cadre->text());
        self::assertSame(0, $this->nombre(VarianteCv::class));
    }

    public function testUnJetonRefuseDonne403SansAppelerLIa(): void
    {
        $metier = $this->metierPret();
        $appels = count($this->ia->prompts);

        $this->envoyer('', ['metier' => (string) $metier->getId(), 'instructions' => 'x'], 'faux');
        $generation = $this->client->getResponse()->getStatusCode();
        $this->envoyer('/metier', ['libelle' => 'Autre métier'], 'faux');
        $creation = $this->client->getResponse()->getStatusCode();

        self::assertSame([403, 403], [$generation, $creation]);
        self::assertCount($appels, $this->ia->prompts);
        self::assertSame(0, $this->nombre(VarianteCv::class));
        self::assertSame(1, $this->nombre(Metier::class));
    }

    public function testUneGenerationDejaEnCoursPourLOffreDonne409SansAppelerLIa(): void
    {
        $metier = $this->metierPret();
        $appels = count($this->ia->prompts);
        $dossier = $this->dossierDonnees().'/verrous';
        mkdir($dossier, 0o700, true);
        $verrou = fopen($dossier.'/postuler-'.$this->offre->getId().'.lock', 'c');
        self::assertTrue(flock($verrou, \LOCK_EX | \LOCK_NB));
        try {
            $this->reponsesIa([BibliothequeCvTest::reponseVariante()]);
            $this->envoyer('', ['metier' => (string) $metier->getId(), 'instructions' => 'Insister sur Symfony.']);
        } finally {
            fclose($verrou);
        }

        self::assertResponseStatusCodeSame(409);
        self::assertCount($appels, $this->ia->prompts);
        self::assertSame(0, $this->nombre(VarianteCv::class));
    }

    public function testUnMetierInconnuDonne422(): void
    {
        $this->envoyer('', ['metier' => '9999', 'instructions' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->ia->prompts);
    }

    public function testUneOffreInexistanteDonne404(): void
    {
        $this->client->request('GET', '/offres/9999/postuler');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/offres/9999/postuler', ['_token' => 'x', 'metier' => '1']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAjouterAuSuiviRevientAPostulerEtNeCreeQuUneCandidature(): void
    {
        $metier = $this->metierPret();
        $this->genererVariante($metier);

        foreach ([1, 2] as $_) {
            $this->envoyer('/suivi', ['metier' => (string) $metier->getId()]);

            self::assertResponseStatusCodeSame(303);
            self::assertSame($this->adresse('?metier='.$metier->getId()), $this->redirection());
        }
        self::assertSame(1, $this->nombre(Candidature::class));
    }

    public function testEnregistrerLaLettreRevientAPostulerAvecSonMessage(): void
    {
        $metier = $this->metierPret();
        $variante = $this->genererVariante($metier);

        $this->envoyer('/lettre', ['metier' => (string) $metier->getId(), 'lettre' => "Madame, Monsieur,\n\nLettre retouchée."]);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($this->adresse('?metier='.$metier->getId()), $this->redirection());
        self::assertSame("Madame, Monsieur,\n\nLettre retouchée.", $this->relire($variante)->getLettre());
        self::assertStringContainsString('Lettre enregistrée', $this->cadre($this->client->followRedirect(), $this->offre)->text());
    }

    public function testUneVarianteFigeeRefuseLaRegenerationSansToucherAuContenu(): void
    {
        $metier = $this->metierPret();
        $variante = $this->genererVariante($metier);
        $this->figer($variante);
        $lettre = $variante->getLettre();
        $appels = count($this->ia->prompts);
        $this->reponsesIa([BibliothequeCvTest::reponseVariante('Autre lettre.')]);

        $this->envoyer('', ['metier' => (string) $metier->getId(), 'instructions' => 'Autre ton.']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount($appels, $this->ia->prompts);
        self::assertSame($lettre, $this->relire($variante)->getLettre());
    }

    public function testUneVarianteFigeeRefuseLaModificationDeLaLettre(): void
    {
        $metier = $this->metierPret();
        $variante = $this->genererVariante($metier);
        $this->figer($variante);
        $lettre = $variante->getLettre();

        $this->envoyer('/lettre', ['metier' => (string) $metier->getId(), 'lettre' => 'Lettre modifiée après envoi.']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($lettre, $this->relire($variante)->getLettre());
    }

    public function testUneVarianteFigeeSeRelitEtSeTelecharge(): void
    {
        $metier = $this->metierPret();
        $variante = $this->genererVariante($metier);
        $this->figer($variante);

        $page = $this->page($metier->getId());

        self::assertResponseIsSuccessful();
        $cadre = $this->cadre($page, $this->offre);
        $this->verifierLiensDesDocuments($cadre, $variante);
        self::assertStringContainsString('Votre offre m\'intéresse beaucoup.', $cadre->text().$cadre->filter('textarea')->text());
    }

    public function testSansIaLaPageRenvoieVersLesReglages(): void
    {
        $this->metierPret();
        $this->sansIa();

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $this->cadre($page, $this->offre)->filter('a[href^="/reglages"]')->count());
    }

    public function testSansProfilLaPageRenvoieVersLeProfil(): void
    {
        $this->em()->remove($this->em()->find(Profil::class, Profil::ID_UNIQUE));
        $this->em()->flush();

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $this->cadre($page, $this->offre)->filter('a[href^="/profil"]')->count());
    }
}
