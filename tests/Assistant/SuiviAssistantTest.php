<?php

declare(strict_types=1);

namespace App\Tests\Assistant;

use App\Assistant\ConstatConfiguration;
use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Tests\Support\BaseDeDonneesTestCase;
use Symfony\Component\Clock\MockClock;

/** État de l'assistant côté serveur : reprise, étapes passées puis reprises, « configuration complète » avec 5 et 6 « bientôt ». */
final class SuiviAssistantTest extends BaseDeDonneesTestCase
{
    /** @param list<EtapeAssistant> $dejaFaites ce que l'instance contient déjà, sans passer par l'assistant */
    private function suivi(array $dejaFaites = []): SuiviAssistant
    {
        $constat = new class($dejaFaites) extends ConstatConfiguration {
            /** @param list<EtapeAssistant> $faites */
            public function __construct(private readonly array $faites)
            {
            }

            public function fait(EtapeAssistant $etape): bool
            {
                return in_array($etape, $this->faites, true);
            }
        };

        return new SuiviAssistant($this->em, $constat, new MockClock('2026-12-24 10:00:00'));
    }

    public function testUneInstanceVidePartDeLEtapeUn(): void
    {
        $suivi = $this->suivi();

        self::assertSame(EtapeAssistant::Fournisseur, $suivi->courante());
        self::assertFalse($suivi->complete());
        foreach (EtapeAssistant::requises() as $etape) {
            self::assertSame(StatutEtape::AFaire, $suivi->statut($etape));
        }
        self::assertSame(StatutEtape::Bientot, $suivi->statut(EtapeAssistant::Installation));
        self::assertSame(StatutEtape::Bientot, $suivi->statut(EtapeAssistant::Mcp));
    }

    public function testLeParcoursReprendALaBonneEtapeMemeAvecUnAutreObjet(): void
    {
        $this->suivi()->marquer(EtapeAssistant::Fournisseur, StatutEtape::Faite);
        $this->suivi()->marquer(EtapeAssistant::Profil, StatutEtape::Faite);
        $this->em->clear();

        self::assertSame(EtapeAssistant::Sources, $this->suivi()->courante(), 'l\'état vit en base, pas dans le navigateur');
    }

    public function testSauterUneEtapePuisLaReprendre(): void
    {
        $suivi = $this->suivi();
        $suivi->marquer(EtapeAssistant::Fournisseur, StatutEtape::Faite);
        $suivi->marquer(EtapeAssistant::Profil, StatutEtape::Passee);

        self::assertSame(EtapeAssistant::Sources, $suivi->courante(), 'l\'étape passée ne bloque pas la suite');
        self::assertSame([EtapeAssistant::Profil], $suivi->aReprendre());

        $suivi->marquer(EtapeAssistant::Sources, StatutEtape::Faite);
        $suivi->marquer(EtapeAssistant::Recherche, StatutEtape::Faite);
        self::assertTrue($suivi->complete(), 'faite ou passée suffit');
        self::assertSame([EtapeAssistant::Profil], $suivi->aReprendre());

        $suivi->marquer(EtapeAssistant::Profil, StatutEtape::Faite);
        self::assertSame([], $suivi->aReprendre());
        self::assertTrue($suivi->complete());
    }

    public function testLaConfigurationEstCompleteAvecLesEtapesCinqEtSixBientot(): void
    {
        $suivi = $this->suivi();
        foreach (EtapeAssistant::requises() as $etape) {
            $suivi->marquer($etape, StatutEtape::Faite);
        }

        self::assertTrue($suivi->complete());
        self::assertNull($suivi->courante());
        $lignes = $suivi->lignes();
        self::assertCount(6, $lignes);
        self::assertSame(StatutEtape::Bientot, $lignes[4]->statut);
        self::assertSame(StatutEtape::Bientot, $lignes[5]->statut);
        self::assertNull($lignes[4]->statut->actionLibelle(), 'pas de « Reprendre » pour une étape bientôt disponible');
    }

    public function testUneEtapeBientotNeSeValidePasEtNeSePassePas(): void
    {
        $suivi = $this->suivi();

        foreach ([EtapeAssistant::Installation, EtapeAssistant::Mcp] as $etape) {
            foreach ([StatutEtape::Faite, StatutEtape::Passee] as $statut) {
                try {
                    $suivi->marquer($etape, $statut);
                    self::fail('Une étape « bientôt » ne doit pas se valider.');
                } catch (ErreurAssistant) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->expectException(ErreurAssistant::class);
        $suivi->marquer(EtapeAssistant::Fournisseur, StatutEtape::Bientot);
    }

    public function testUneEtapeEnErreurSeReprendEtGardeSonMessage(): void
    {
        $suivi = $this->suivi();
        $suivi->marquer(EtapeAssistant::Fournisseur, StatutEtape::Faite);
        $suivi->marquer(EtapeAssistant::Profil, StatutEtape::Erreur, 'Claude Code : non connecté.');

        self::assertSame(EtapeAssistant::Profil, $suivi->courante());
        self::assertSame('Claude Code : non connecté.', $suivi->detail(EtapeAssistant::Profil));
        self::assertSame([EtapeAssistant::Profil], $suivi->aReprendre());
    }

    public function testUneInstanceDejaConfigureeNEstPasRedemandee(): void
    {
        $suivi = $this->suivi([EtapeAssistant::Fournisseur, EtapeAssistant::Profil]);

        self::assertSame(StatutEtape::Faite, $suivi->statut(EtapeAssistant::Fournisseur));
        self::assertSame(EtapeAssistant::Sources, $suivi->courante());

        $suivi->marquer(EtapeAssistant::Profil, StatutEtape::Passee);
        self::assertSame(StatutEtape::Passee, $suivi->statut(EtapeAssistant::Profil), 'un choix enregistré l\'emporte sur le constat');
    }

    public function testLesErreursParElementSontGardees(): void
    {
        $suivi = $this->suivi();
        $suivi->marquer(EtapeAssistant::Sources, StatutEtape::Faite, null, ['france_travail' => 'France Travail : jeton refusé.']);
        $this->em->clear();

        self::assertSame(['france_travail' => 'France Travail : jeton refusé.'], $this->suivi()->erreurs(EtapeAssistant::Sources));
    }
}
