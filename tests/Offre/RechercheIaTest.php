<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurIa;
use App\Offre\ErreurSource;
use App\Offre\Source\RechercheIa;
use App\Recherche\CritereRecherche;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\FournisseurWebFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

/** Recherche d'offres par l'IA : faux fournisseur, aucune CLI lancée, entreprises fictives. */
final class RechercheIaTest extends TestCase
{
    /** @return array<string, mixed> */
    private function offre(string $url, string $date, string $intitule = 'Développeur PHP'): array
    {
        return [
            'intitule' => $intitule, 'entreprise' => 'Exemple SA', 'lieu' => 'Exempleville', 'remote' => false,
            'contrat' => 'CDI', 'date_publication' => $date, 'salaire' => '45 k€', 'url' => $url,
            'source' => 'exemple-emploi.test', 'description' => 'Poste fictif.',
        ];
    }

    private function source(FournisseurIa $fournisseur, ?ArrayAdapter $cache = null, ?MockClock $horloge = null): RechercheIa
    {
        return new RechercheIa(Montage::registre($fournisseur), $cache ?? new ArrayAdapter(), $horloge ?? new MockClock('2026-12-24 10:00:00'));
    }

    public function testConvertitUneReponseEtEcarteLesOffresInvalides(): void
    {
        $fournisseur = new FournisseurWebFactice(['offres' => [
            $this->offre('https://exemple.test/offres/1?utm_source=x#haut', '2026-12-20'),
            $this->offre('https://exemple.test/offres/ancienne', '2026-10-01'),
            $this->offre('javascript:alert(1)', '2026-12-20'),
            $this->offre('https://exemple.test/offres/1/', '2026-12-21'),
        ]]);

        $resultat = $this->source($fournisseur)->rechercher(new CritereRecherche('PHP', false, 'Exempleville', 20));

        self::assertFalse($resultat->complet, 'jamais complet : l\'IA ne fait rien expirer');
        self::assertCount(1, $resultat->offres, 'trop ancienne et sans URL écartées, doublon d\'URL fusionné');
        $offre = $resultat->offres[0];
        self::assertSame('ia', $offre->source);
        self::assertSame('Exemple SA', $offre->entreprise);
        self::assertSame('Exempleville', $offre->lieu);
        self::assertSame('2026-12-20', $offre->publieeLe?->format('Y-m-d'));
        self::assertSame('via exemple-emploi.test — Poste fictif.', $offre->description);
        self::assertSame(sha1('exemple.test/offres/1'), $offre->idExterne);
    }

    public function testReinterrogeToutesLesSixHeuresSeulement(): void
    {
        $fournisseur = new FournisseurWebFactice(['offres' => [$this->offre('https://exemple.test/offres/1', '2026-12-20')]]);
        $horloge = new MockClock('2026-12-24 10:00:00');
        $source = $this->source($fournisseur, new ArrayAdapter(), $horloge);
        $critere = new CritereRecherche('PHP ou Symfony', true);

        self::assertTrue($source->due($critere));
        $source->rechercher($critere);
        self::assertFalse($source->due($critere));

        $horloge->sleep(6 * 3600 - 1);
        self::assertFalse($source->due($critere));
        self::assertCount(1, $source->rechercher($critere)->offres, 'avant 6 h : le cache, sans appel');
        self::assertSame(1, $fournisseur->appels);

        $horloge->sleep(1);
        self::assertTrue($source->due($critere));
        $source->rechercher($critere);
        self::assertSame(2, $fournisseur->appels, 'à 6 h : un nouvel appel');
    }

    public function testUnSeulAppelParCritereDansLesSixHeures(): void
    {
        $fournisseur = new FournisseurWebFactice(['offres' => [$this->offre('https://exemple.test/offres/1', '2026-12-20')]]);
        $cache = new ArrayAdapter();
        $critere = new CritereRecherche('PHP', true);

        self::assertCount(1, $this->source($fournisseur, $cache)->rechercher($critere)->offres);
        self::assertCount(1, $this->source($fournisseur, $cache)->rechercher($critere)->offres);
        self::assertSame(1, $fournisseur->appels, 'la deuxième exécution lit le cache');

        $this->source($fournisseur, $cache)->rechercher(new CritereRecherche('Symfony', true));
        self::assertSame(2, $fournisseur->appels, 'un autre critère fait un autre appel');
    }

    public function testEnCacheNAppelleJamaisLeFournisseur(): void
    {
        $fournisseur = new FournisseurWebFactice(['offres' => [$this->offre('https://exemple.test/offres/1', '2026-12-20')]]);
        $source = $this->source($fournisseur);
        $critere = new CritereRecherche('PHP', true);

        self::assertSame([], $source->enCache($critere)->offres);
        $source->rechercher($critere);
        self::assertCount(1, $source->enCache($critere)->offres);
        self::assertSame(1, $fournisseur->appels);
    }

    public function testUneErreurIaDevientUneErreurSourceMemorisee(): void
    {
        $fournisseur = new FournisseurWebFactice(ErreurFournisseur::nonConnecte('Claude Code', 'jeton expiré'));
        $source = $this->source($fournisseur);

        foreach ([new CritereRecherche('PHP', true), new CritereRecherche('Symfony', true)] as $critere) {
            try {
                $source->rechercher($critere);
                self::fail('Une ErreurSource était attendue.');
            } catch (ErreurSource $e) {
                self::assertStringContainsString('Recherche par l\'IA', $e->getMessage());
                self::assertStringContainsString('jeton expiré', $e->getMessage());
            }
        }
        self::assertSame(1, $fournisseur->appels, 'l\'erreur est mémorisée pour le reste du processus');
    }

    public function testNonConfigureeSiLeFournisseurActifNAPasLeWeb(): void
    {
        $source = $this->source(new FournisseurFactice([], 'claude'));

        self::assertFalse($source->estConfiguree());
        self::assertFalse($source->accepte(new CritereRecherche('PHP', true)));
        self::assertTrue($this->source(new FournisseurWebFactice([]))->estConfiguree());
    }

    public function testAccepteFullRemoteEtVilleRayonSeulement(): void
    {
        $source = $this->source(new FournisseurWebFactice([]));

        self::assertTrue($source->accepte(new CritereRecherche('PHP', true)));
        self::assertTrue($source->accepte(new CritereRecherche('PHP', false, 'Exempleville', 20)));
        self::assertFalse($source->accepte(new CritereRecherche('PHP', false)));
    }
}
