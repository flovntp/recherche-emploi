<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Bibliotheque\Metier;
use App\Bibliotheque\VarianteCv;
use App\Candidature\StatutCandidature;
use App\Ia\ErreurFournisseur;
use App\Offre\Offre;
use App\Tests\Bibliotheque\BibliothequeCvTest;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/** Postuler : refaire seulement le CV adapté ou seulement la lettre, et ce que l'écran propose. */
final class PostulerRefaireTest extends NavigateurTestCase
{
    private const LETTRE_RETOUCHEE = "Madame, Monsieur,\n\nLettre retouchée à la main.";
    private const MESSAGE_CV = 'CV adapté refait, la lettre est inchangée.';
    private const MESSAGE_LETTRE = 'Lettre refaite, le CV adapté est inchangé.';
    private const MESSAGE_CONFIRMER = 'Cette lettre a peut-être été retouchée : confirmez pour la remplacer.';

    private Offre $offre;
    private Metier $metier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Développeur PHP senior');
        $this->metier = $this->metierPret();
    }

    private function adresse(): string
    {
        return '/offres/'.$this->offre->getId().'/postuler';
    }

    /** @param array<string, string> $champs */
    private function envoyer(array $champs, ?string $jeton = null): Crawler
    {
        $jeton ??= $this->jetonPostuler($this->offre);
        $champs += ['metier' => (string) $this->metier->getId(), 'instructions' => 'Insister sur Symfony.'];

        return $this->client->request('POST', $this->adresse(), $champs + ['_token' => $jeton]);
    }

    private function page(): Crawler
    {
        return $this->cadre($this->client->request('GET', $this->adresse().'?metier='.$this->metier->getId()), $this->offre);
    }

    private function relire(VarianteCv $variante): VarianteCv
    {
        $this->em()->clear();

        return $this->em()->find(VarianteCv::class, $variante->getId());
    }

    private function varianteRetouchee(): VarianteCv
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $this->bibliotheque()->enregistrerLettre($variante, self::LETTRE_RETOUCHEE);

        return $variante;
    }

    /** @return array<string, mixed> */
    private static function reponseCvSeul(): array
    {
        $reponse = BibliothequeCvTest::reponseVariante('', 'français');
        unset($reponse['lettre']);
        $reponse['accroche'] = 'Accroche refaite fictive.';

        return $reponse;
    }

    private function appels(): int
    {
        return count($this->ia->prompts);
    }

    public function testRefaireLeCvRedirigeEtAnnonceQueLaLettreEstInchangee(): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $lettre = $variante->getLettre();
        $this->reponsesIa([self::reponseCvSeul()]);

        $this->envoyer(['partie' => 'cv']);

        self::assertResponseStatusCodeSame(303);
        $relue = $this->relire($variante);
        self::assertSame($lettre, $relue->getLettre());
        self::assertSame('Accroche refaite fictive.', $relue->getContenu()->accroche);
        self::assertSame('Insister sur Symfony.', $relue->getInstructions());
        self::assertStringContainsString(self::MESSAGE_CV, $this->cadre($this->client->followRedirect(), $this->offre)->text());
    }

    public function testRefaireLaLettreRedirigeEtAnnonceQueLeCvEstInchange(): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $contenu = $variante->getContenu()->versTableau();
        $this->reponsesIa([['lettre' => 'Lettre refaite fictive.']]);

        $this->envoyer(['partie' => 'lettre']);

        self::assertResponseStatusCodeSame(303);
        $relue = $this->relire($variante);
        self::assertSame('Lettre refaite fictive.', $relue->getLettre());
        self::assertSame($contenu, $relue->getContenu()->versTableau());
        self::assertStringContainsString(self::MESSAGE_LETTRE, $this->cadre($this->client->followRedirect(), $this->offre)->text());
    }

    public function testSansPartieLeCvEtLaLettreSontRefaitsEnsemble(): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $this->reponsesIa([BibliothequeCvTest::reponseVariante('Lettre complète fictive.')]);

        $this->envoyer([]);

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Lettre complète fictive.', $this->relire($variante)->getLettre());
    }

    public function testUnePartieInconnueDonne422SansAppelerLIa(): void
    {
        $this->varianteGeneree($this->metier, $this->offre);
        $avant = $this->appels();

        $this->envoyer(['partie' => 'photo']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($avant, $this->appels());
    }

    /** @return iterable<string, array{string}> */
    public static function partiesValides(): iterable
    {
        yield 'cv' => ['cv'];
        yield 'lettre' => ['lettre'];
    }

    #[DataProvider('partiesValides')]
    public function testUnePartieSansVarianteDonne422SansAppelerLIa(string $partie): void
    {
        $avant = $this->appels();

        $this->envoyer(['partie' => $partie]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($avant, $this->appels());
        self::assertSame(0, $this->em()->getRepository(VarianteCv::class)->count([]));
    }

    public function testUneLettreRetoucheeSansConfirmationDonne422SansAppelerLIa(): void
    {
        $variante = $this->varianteRetouchee();
        $this->reponsesIa([['lettre' => 'Lettre refaite fictive.']]);
        $avant = $this->appels();

        $this->envoyer(['partie' => 'lettre']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::MESSAGE_CONFIRMER, $this->contenu());
        self::assertSame($avant, $this->appels());
        self::assertSame(self::LETTRE_RETOUCHEE, $this->relire($variante)->getLettre());
    }

    public function testUneLettreRetoucheeSeRemplaceAvecLaConfirmation(): void
    {
        $variante = $this->varianteRetouchee();
        $this->reponsesIa([['lettre' => 'Lettre refaite fictive.']]);

        $this->envoyer(['partie' => 'lettre', 'confirme' => '1']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Lettre refaite fictive.', $this->relire($variante)->getLettre());
    }

    public function testRefaireTousLesDeuxSansConfirmationEcraseDoncEstRefuseSiLaLettreEstRetouchee(): void
    {
        $variante = $this->varianteRetouchee();
        $avant = $this->appels();

        $this->envoyer([]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($avant, $this->appels());
        self::assertSame(self::LETTRE_RETOUCHEE, $this->relire($variante)->getLettre());
    }

    public function testRefaireLeCvAvecUneLettreRetoucheeNeDemandePasDeConfirmation(): void
    {
        $variante = $this->varianteRetouchee();
        $this->reponsesIa([self::reponseCvSeul()]);

        $this->envoyer(['partie' => 'cv']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(self::LETTRE_RETOUCHEE, $this->relire($variante)->getLettre());
    }

    #[DataProvider('partiesValides')]
    public function testUneErreurDeLIaDonne502EtGardeLaVariante(string $partie): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $lettre = $variante->getLettre();
        $this->reponsesIa([new ErreurFournisseur('Délai dépassé.')]);

        $this->envoyer(['partie' => $partie]);

        self::assertResponseStatusCodeSame(502);
        self::assertSame($lettre, $this->relire($variante)->getLettre());
    }

    #[DataProvider('partiesValides')]
    public function testUnJetonRefuseDonne403SansAppelerLIa(string $partie): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $lettre = $variante->getLettre();
        $this->reponsesIa([['lettre' => 'Lettre refaite fictive.']]);
        $avant = $this->appels();

        $this->envoyer(['partie' => $partie], 'faux');

        self::assertResponseStatusCodeSame(403);
        self::assertSame($avant, $this->appels());
        self::assertSame($lettre, $this->relire($variante)->getLettre());
    }

    public function testUneGenerationEnCoursDonne409SansAppelerLIa(): void
    {
        $this->varianteGeneree($this->metier, $this->offre);
        $avant = $this->appels();
        $dossier = $this->dossierDonnees().'/verrous';
        mkdir($dossier, 0o700, true);
        $verrou = fopen($dossier.'/postuler-'.$this->offre->getId().'.lock', 'c');
        self::assertTrue(flock($verrou, \LOCK_EX | \LOCK_NB));
        try {
            $this->reponsesIa([['lettre' => 'Lettre refaite fictive.']]);
            $this->envoyer(['partie' => 'lettre']);
        } finally {
            fclose($verrou);
        }

        self::assertResponseStatusCodeSame(409);
        self::assertSame($avant, $this->appels());
    }

    public function testUneVarianteEnvoyeeDonne422SansAppelerLIa(): void
    {
        $variante = $this->varianteGeneree($this->metier, $this->offre);
        $this->candidature($this->offre, StatutCandidature::Envoyee, $variante);
        $avant = $this->appels();

        $this->envoyer(['partie' => 'cv']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($avant, $this->appels());
    }

    public function testAvecUneVarianteLeFormulaireProposeRefaireLeCvOuLaLettre(): void
    {
        $this->varianteGeneree($this->metier, $this->offre);

        $cadre = $this->page();

        self::assertSame(['Refaire la lettre'], $this->boutons($cadre, '[data-confirmation-target="action"] button[name="partie"][value="lettre"]'));
        self::assertSame(['Refaire le CV adapté'], $this->boutons($cadre, 'button[type="submit"][name="partie"][value="cv"]'));
        self::assertStringNotContainsString('Régénérer le CV adapté et la lettre', $cadre->text());
    }

    public function testSansVarianteUnSeulBoutonGenereToutSansPartie(): void
    {
        $cadre = $this->page();

        self::assertCount(0, $cadre->filter('[name="partie"]'));
        self::assertStringContainsString('Générer le CV adapté et la lettre', $cadre->text());
    }

    public function testUneLettreRetoucheeDemandeDeConfirmerLeRemplacement(): void
    {
        $this->varianteRetouchee();

        self::assertSame('true', $this->page()->filter('[data-controller="confirmation"]')->attr('data-confirmation-requise-value'));
    }

    public function testUneLettreNonRetoucheeNeDemandePasDeConfirmer(): void
    {
        $this->varianteGeneree($this->metier, $this->offre);

        self::assertSame('false', $this->page()->filter('[data-controller="confirmation"]')->attr('data-confirmation-requise-value'));
    }

    /** Fermée, la boîte reste dans la page : le navigateur l'ouvre aussi pour un texte tapé et pas encore enregistré. */
    public function testLaBoiteDeConfirmationEstFermeeEtNEnvoieRienALOuverture(): void
    {
        $this->varianteRetouchee();

        $boite = $this->page()->filter('[data-confirmation-target="boite"]');

        self::assertNotNull($boite->attr('hidden'));
        self::assertStringContainsString('Remplacer cette lettre ?', $boite->text());
        self::assertNotNull($boite->filter('input[name="confirme"]')->attr('disabled'));
    }

    public function testLeFormulaireGardeSonAttenteEtSonRepere(): void
    {
        $this->varianteGeneree($this->metier, $this->offre);

        self::assertCount(1, $this->page()->filter('form[data-postuler-generation][data-controller~="action-longue"]'));
    }

    /** @return list<string> */
    private function boutons(Crawler $cadre, string $selecteur): array
    {
        return $cadre->filter($selecteur)->each(static fn (Crawler $bouton): string => $bouton->text());
    }
}
