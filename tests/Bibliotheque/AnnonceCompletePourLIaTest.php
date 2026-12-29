<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\Metier;
use App\Bibliotheque\PartieVariante;
use App\Bibliotheque\VarianteCv;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Tests\Support\NavigateurTestCase;

/** L'IA reçoit le texte entier de l'annonce (et plus seulement ses 600 premiers caractères) pour le CV adapté et la lettre. */
final class AnnonceCompletePourLIaTest extends NavigateurTestCase
{
    private const MOT_FINAL = 'Zorglubine';
    private const RESUME = 'Résumé court de l\'offre fictive.';

    private Metier $metier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->metier = $this->metierPret('Architecte IA');
    }

    private function offreAvecTexte(?string $texteComplet): Offre
    {
        $brute = new OffreBrute('jobicy', '42', 'Architecte IA senior', 'Acme', remote: true, url: 'https://exemple.test/annonce/42', description: self::RESUME, texteComplet: $texteComplet);

        return static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0];
    }

    private function annonceLongue(): string
    {
        $texte = str_repeat('Vous concevez des solutions d\'IA pour des clients fictifs. ', 25).self::MOT_FINAL;
        self::assertGreaterThan(Offre::DESCRIPTION_MAX, mb_strlen($texte));

        return $texte;
    }

    private function dernierPrompt(): string
    {
        return $this->ia->prompts[array_key_last($this->ia->prompts)];
    }

    /** @return array<string, mixed> */
    private static function reponseCvSeul(): array
    {
        $reponse = BibliothequeCvTest::reponseVariante('', 'français');
        unset($reponse['lettre']);

        return $reponse;
    }

    private function varianteExistante(Offre $offre): VarianteCv
    {
        return $this->varianteGeneree($this->metier, $offre);
    }

    public function testLaVarianteCompleteEnvoieLeTexteEntierDeLAnnonce(): void
    {
        $offre = $this->offreAvecTexte($this->annonceLongue());
        $this->reponsesIa([BibliothequeCvTest::reponseVariante()]);

        $this->variante($this->metier, $offre);

        self::assertStringContainsString(self::MOT_FINAL, $this->dernierPrompt());
    }

    public function testRefaireSeulementLeCvEnvoieLeTexteEntierDeLAnnonce(): void
    {
        $variante = $this->varianteExistante($this->offreAvecTexte($this->annonceLongue()));
        $this->reponsesIa([self::reponseCvSeul()]);

        $this->bibliotheque()->refaire($variante, PartieVariante::Cv, 'Consignes.');

        self::assertStringContainsString(self::MOT_FINAL, $this->dernierPrompt());
    }

    public function testRefaireSeulementLaLettreEnvoieLeTexteEntierDeLAnnonce(): void
    {
        $variante = $this->varianteExistante($this->offreAvecTexte($this->annonceLongue()));
        $this->reponsesIa([['lettre' => 'Nouvelle lettre fictive.']]);

        $this->bibliotheque()->refaire($variante, PartieVariante::Lettre, 'Consignes.');

        self::assertStringContainsString(self::MOT_FINAL, $this->dernierPrompt());
    }

    public function testSansTexteCompletLIaRecoitLaDescriptionDeLOffre(): void
    {
        $offre = $this->offreAvecTexte(null);
        $this->reponsesIa([BibliothequeCvTest::reponseVariante()]);

        $this->variante($this->metier, $offre);

        self::assertStringContainsString(self::RESUME, $this->dernierPrompt());
    }
}
