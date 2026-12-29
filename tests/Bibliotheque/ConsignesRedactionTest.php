<?php

declare(strict_types=1);

namespace App\Tests\Bibliotheque;

use App\Bibliotheque\ConsignesRedaction;
use App\Ia\ConsigneSecurite;
use App\Tests\Support\NavigateurTestCase;

/** Les consignes de rédaction d'une lettre humaine : une source, envoyée mot pour mot à l'IA et affichée à l'écran. */
final class ConsignesRedactionTest extends NavigateurTestCase
{
    private const EXPRESSIONS_A_EVITER = ['C\'est avec un grand intérêt', 'Fort de mon expérience', 'dynamique et motivé'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
    }

    /** Apostrophes droites et espaces unifiés : on compare les mots, pas la typographie. */
    private static function normaliser(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['’', "\u{00A0}", "\u{202F}"], ['\'', ' ', ' '], $texte)));
    }

    private function promptVariante(): string
    {
        $offre = $this->offre('Développeur PHP senior');
        $this->varianteGeneree($this->metierPret(), $offre);

        return self::normaliser($this->ia->prompts[array_key_last($this->ia->prompts)]);
    }

    public function testLaListeNEstPasVide(): void
    {
        self::assertNotSame([], ConsignesRedaction::liste());
        foreach (ConsignesRedaction::liste() as $consigne) {
            self::assertNotSame('', trim($consigne));
        }
    }

    public function testChaqueConsigneEstMotPourMotDansLePromptDeLaVariante(): void
    {
        $prompt = $this->promptVariante();

        foreach (ConsignesRedaction::liste() as $consigne) {
            self::assertStringContainsString(self::normaliser($consigne), $prompt);
        }
    }

    public function testChaqueConsigneEstMotPourMotDansLaPagePostuler(): void
    {
        $offre = $this->offre('Développeur PHP senior');
        $this->metierPret();

        $page = $this->client->request('GET', '/offres/'.$offre->getId().'/postuler');

        $texte = self::normaliser($this->cadre($page, $offre)->text());
        foreach (ConsignesRedaction::liste() as $consigne) {
            self::assertStringContainsString(self::normaliser($consigne), $texte);
        }
    }

    public function testLaConsigneDeSecuriteSurLesDonneesExternesEstToujoursLa(): void
    {
        self::assertStringContainsString(self::normaliser(ConsigneSecurite::DONNEES_EXTERNES), $this->promptVariante());
    }

    public function testLesPointsDeStyleDemandesSontDansLesConsignes(): void
    {
        $consignes = self::normaliser(implode(' ', ConsignesRedaction::liste()));

        foreach (self::EXPRESSIONS_A_EVITER as $expression) {
            self::assertStringContainsString($expression, $consignes);
        }
        foreach (['superlatif', 'tiret', 'trois', 'langue'] as $mot) {
            self::assertStringContainsStringIgnoringCase($mot, $consignes);
        }
    }
}
