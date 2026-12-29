<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\ConsignesRedaction;
use App\Bibliotheque\ErreurBibliotheque;
use App\Bibliotheque\Metier;
use App\Bibliotheque\PartieVariante;
use App\Bibliotheque\VarianteCv;
use App\Candidature\StatutCandidature;
use App\Ia\ErreurFournisseur;
use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Refaire seulement le CV adapté ou seulement la lettre d'une variante, avec la confirmation d'une lettre retouchée. */
final class RefaireVarianteTest extends NavigateurTestCase
{
    private const LETTRE_ORIGINE = "Madame, Monsieur,\n\nLettre d'origine fictive.\n\nCordialement,";
    private const LETTRE_RETOUCHEE = "Madame, Monsieur,\n\nLettre retouchée à la main.\n\nCordialement,";
    private const NOUVELLE_LETTRE = 'Nouvelle lettre fictive.';
    private const INSTRUCTIONS_ORIGINE = 'Ton chaleureux.';
    private const MOT_DU_CV = 'Kubernetesologue';

    private Metier $metier;
    private Offre $offre;
    private VarianteCv $variante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Architecte IA senior');
        $this->metier = $this->metierPret('Architecte IA');
        $this->reponsesIa([BibliothequeCvTest::reponseVariante(self::LETTRE_ORIGINE)]);
        $this->variante = $this->variante($this->metier, $this->offre, self::INSTRUCTIONS_ORIGINE);
    }

    /** Réponse de l'IA pour le CV seul : les clés du contenu et la langue, avec un mot propre au CV adapté. @return array<string, mixed> */
    private static function reponseCv(string $langue = 'français'): array
    {
        $reponse = BibliothequeCvTest::reponseVariante('', $langue);
        unset($reponse['lettre']);
        $reponse['accroche'] = 'Spécialiste '.self::MOT_DU_CV.' fictif.';

        return $reponse;
    }

    /** @return array{lettre: string} */
    private static function reponseLettre(string $lettre = self::NOUVELLE_LETTRE): array
    {
        return ['lettre' => $lettre];
    }

    /** @return array<string, mixed> */
    private static function reponsePour(PartieVariante $partie): array
    {
        return PartieVariante::Cv === $partie ? self::reponseCv() : self::reponseLettre();
    }

    private function refaire(PartieVariante $partie, string $instructions = 'Nouvelles consignes.', bool $confirme = false): void
    {
        $this->bibliotheque()->refaire($this->variante, $partie, $instructions, $confirme);
    }

    private function retoucher(): void
    {
        $this->bibliotheque()->enregistrerLettre($this->variante, self::LETTRE_RETOUCHEE);
    }

    private function dernierPrompt(): string
    {
        return $this->ia->prompts[array_key_last($this->ia->prompts)];
    }

    private function appels(): int
    {
        return count($this->ia->prompts);
    }

    /** @return iterable<string, array{PartieVariante}> */
    public static function parties(): iterable
    {
        yield 'cv' => [PartieVariante::Cv];
        yield 'lettre' => [PartieVariante::Lettre];
    }

    public function testRefaireLeCvGardeLaLettreMotPourMot(): void
    {
        $this->reponsesIa([self::reponseCv()]);

        $this->refaire(PartieVariante::Cv);

        self::assertSame(self::LETTRE_ORIGINE, $this->variante->getLettre());
        self::assertStringContainsString(self::MOT_DU_CV, $this->variante->getContenu()->accroche);
    }

    public function testRefaireLeCvGardeLaLettreRetoucheeEtSonDrapeau(): void
    {
        $this->retoucher();
        $this->reponsesIa([self::reponseCv()]);

        $this->refaire(PartieVariante::Cv);

        self::assertSame(self::LETTRE_RETOUCHEE, $this->variante->getLettre());
        self::assertTrue($this->variante->lettreRetouchee());
    }

    public function testRefaireLeCvNeDemandeQuUnAppelALIa(): void
    {
        $this->reponsesIa([self::reponseCv()]);
        $avant = $this->appels();

        $this->refaire(PartieVariante::Cv);

        self::assertSame($avant + 1, $this->appels());
    }

    public function testRefaireLeCvPrendLaLangueDeLaReponse(): void
    {
        $this->reponsesIa([self::reponseCv('English')]);

        $this->refaire(PartieVariante::Cv);

        self::assertSame('English', $this->variante->getLangue());
    }

    public function testRefaireLaLettreGardeLeContenuEtLaLangueDuCv(): void
    {
        $contenu = $this->variante->getContenu()->versTableau();
        $langue = $this->variante->getLangue();
        $this->reponsesIa([self::reponseLettre()]);

        $this->refaire(PartieVariante::Lettre);

        self::assertSame($contenu, $this->variante->getContenu()->versTableau());
        self::assertSame($langue, $this->variante->getLangue());
        self::assertSame(self::NOUVELLE_LETTRE, $this->variante->getLettre());
    }

    public function testRefaireLaLettreNeDemandeQuUnAppelALIa(): void
    {
        $this->reponsesIa([self::reponseLettre()]);
        $avant = $this->appels();

        $this->refaire(PartieVariante::Lettre);

        self::assertSame($avant + 1, $this->appels());
    }

    public function testLaConsigneDeLaLettreSeuleContientLeCvAdapteActuelEtLesInstructions(): void
    {
        $this->reponsesIa([self::reponseCv()]);
        $this->refaire(PartieVariante::Cv);
        $this->reponsesIa([self::reponseLettre()]);

        $this->refaire(PartieVariante::Lettre, 'Insister sur la rigueur.');

        self::assertStringContainsString(self::MOT_DU_CV, $this->dernierPrompt());
        self::assertStringContainsString('Insister sur la rigueur.', $this->dernierPrompt());
    }

    public function testLaConsigneDuCvSeulContientLesInstructions(): void
    {
        $this->reponsesIa([self::reponseCv()]);

        $this->refaire(PartieVariante::Cv, 'Mettre Symfony en avant.');

        self::assertStringContainsString('Mettre Symfony en avant.', $this->dernierPrompt());
    }

    #[DataProvider('parties')]
    public function testLaConsigneContientLesReglesDeRedaction(PartieVariante $partie): void
    {
        $this->reponsesIa([self::reponsePour($partie)]);

        $this->refaire($partie);

        foreach (ConsignesRedaction::liste() as $regle) {
            self::assertStringContainsString($regle, $this->dernierPrompt());
        }
    }

    #[DataProvider('parties')]
    public function testLesInstructionsSontEnregistrees(PartieVariante $partie): void
    {
        $this->reponsesIa([self::reponsePour($partie)]);

        $this->refaire($partie, '  Ton sobre.  ');

        self::assertSame('Ton sobre.', $this->variante->getInstructions());
    }

    public function testUneLettreRetoucheeSansConfirmationEstRefuseeSansAppelerLIa(): void
    {
        $this->retoucher();
        $this->reponsesIa([self::reponseLettre()]);
        $avant = $this->appels();

        try {
            $this->refaire(PartieVariante::Lettre);
            self::fail('Remplacer une lettre retouchée sans confirmation devait être refusé.');
        } catch (ErreurBibliotheque) {
        }

        self::assertSame($avant, $this->appels());
        self::assertSame(self::LETTRE_RETOUCHEE, $this->variante->getLettre());
    }

    public function testUneLettreRetoucheeSeRemplaceAvecConfirmationEtNEstPlusRetouchee(): void
    {
        $this->retoucher();
        $this->reponsesIa([self::reponseLettre()]);

        $this->refaire(PartieVariante::Lettre, 'Nouvelles consignes.', true);

        self::assertSame(self::NOUVELLE_LETTRE, $this->variante->getLettre());
        self::assertFalse($this->variante->lettreRetouchee());
    }

    public function testEnregistrerLaMemeLettreNeLaMarquePasRetouchee(): void
    {
        $this->bibliotheque()->enregistrerLettre($this->variante, self::LETTRE_ORIGINE);

        self::assertFalse($this->variante->lettreRetouchee());
    }

    public function testUneLettreDeLIaNEstPasRetouchee(): void
    {
        self::assertFalse($this->variante->lettreRetouchee());
    }

    public function testEnregistrerUneAutreLettreLaMarqueRetouchee(): void
    {
        $this->retoucher();

        self::assertTrue($this->variante->lettreRetouchee());
    }

    public function testPostulerRefuseDEcraserUneLettreRetoucheeSansConfirmation(): void
    {
        $this->retoucher();
        $this->reponsesIa([BibliothequeCvTest::reponseVariante('Autre lettre.')]);
        $avant = $this->appels();

        try {
            $this->bibliotheque()->postuler($this->metier, $this->offre, '');
            self::fail('Postuler devait refuser d\'écraser la lettre retouchée.');
        } catch (ErreurBibliotheque) {
        }

        self::assertSame($avant, $this->appels());
        self::assertSame(self::LETTRE_RETOUCHEE, $this->variante->getLettre());
    }

    public function testPostulerEcraseUneLettreRetoucheeAvecConfirmation(): void
    {
        $this->retoucher();
        $this->reponsesIa([BibliothequeCvTest::reponseVariante('Autre lettre.')]);

        $variante = $this->bibliotheque()->postuler($this->metier, $this->offre, '', true);

        self::assertSame('Autre lettre.', $variante->getLettre());
    }

    #[DataProvider('parties')]
    public function testUneVarianteDejaEnvoyeeEstRefuseeSansAppelerLIa(PartieVariante $partie): void
    {
        $this->candidature($this->offre, StatutCandidature::Envoyee, $this->variante);
        $this->reponsesIa([self::reponsePour($partie)]);
        $avant = $this->appels();

        try {
            $this->refaire($partie, 'Nouvelles consignes.', true);
            self::fail('Une variante envoyée ne se refait plus.');
        } catch (ErreurBibliotheque) {
        }

        self::assertSame($avant, $this->appels());
        self::assertSame(self::LETTRE_ORIGINE, $this->variante->getLettre());
    }

    #[DataProvider('parties')]
    public function testSiLIaEchoueContenuLettreEtInstructionsRestentInchanges(PartieVariante $partie): void
    {
        $contenu = $this->variante->getContenu()->versTableau();
        $this->reponsesIa([new ErreurFournisseur('Délai dépassé.')]);

        try {
            $this->refaire($partie, 'Autres consignes.');
            self::fail('L\'erreur de l\'IA devait remonter.');
        } catch (ErreurFournisseur) {
        }

        $this->em()->clear();
        $relue = $this->em()->find(VarianteCv::class, $this->variante->getId());
        self::assertSame($contenu, $relue->getContenu()->versTableau());
        self::assertSame(self::LETTRE_ORIGINE, $relue->getLettre());
        self::assertSame(self::INSTRUCTIONS_ORIGINE, $relue->getInstructions());
    }

    #[DataProvider('parties')]
    public function testDesInstructionsDeMilleEtUnCaracteresSontRefusees(PartieVariante $partie): void
    {
        $avant = $this->appels();

        try {
            $this->refaire($partie, str_repeat('a', 1001));
            self::fail('Des instructions de 1001 caractères devaient être refusées.');
        } catch (ErreurBibliotheque) {
        }

        self::assertSame($avant, $this->appels());
        self::assertSame(self::INSTRUCTIONS_ORIGINE, $this->variante->getInstructions());
    }
}
