<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Bibliotheque\Metier;
use App\Candidature\Candidature;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\StatutCandidature;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\Application\ResultatApplication;
use App\Mcp\ErreurMcp;
use App\Mcp\Outil\OutilsBibliotheque;
use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Outil\OutilsRecherche;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Profil\Profil;
use App\Recherche\Recherche;

/**
 * L'appli applique (une seule fois, en tout ou en partie) ou annule ; les outils MCP n'y ont pas accès.
 * Chaque test relit la proposition juste avant de la traiter : les lectures de contrôle vident l'EntityManager.
 */
final class AppliqueurPropositionsTest extends BaseMcpTestCase
{
    private function appliqueur(): AppliqueurPropositions
    {
        return $this->service(AppliqueurPropositions::class);
    }

    private function relire(int $id): PropositionEcriture
    {
        return $this->proposition(['proposition_id' => $id]);
    }

    /** @param list<int>|null $positions */
    private function appliquer(int $id, ?array $positions = null): ResultatApplication
    {
        return $this->appliqueur()->appliquer($this->relire($id), $positions);
    }

    private function candidature(string $entreprise): ?Candidature
    {
        $this->em->clear();

        return $this->em->getRepository(Candidature::class)->findOneBy(['entreprise' => $entreprise]);
    }

    private function profil(): Profil
    {
        $this->em->clear();
        $profil = $this->em->find(Profil::class, Profil::ID_UNIQUE);
        self::assertInstanceOf(Profil::class, $profil);

        return $profil;
    }

    /** @return int numéro de la proposition de la candidature « Acme Exemple » */
    private function proposerAcme(): int
    {
        $reponse = $this->json($this->service(OutilsSuiviEcriture::class)->proposerCandidature(
            entreprise: 'Acme Exemple',
            poste: 'Architecte IA',
            statut: StatutCandidature::Envoyee,
            date_envoi: '2026-12-20',
        ));

        return (int) $reponse['proposition_id'];
    }

    public function testUneCandidatureProposeePuisAppliqueeExisteAvecSonHistoriqueEtSaRelance(): void
    {
        $id = $this->proposerAcme();
        self::assertNull($this->candidature('Acme Exemple'));

        $resultat = $this->appliquer($id);

        self::assertSame(1, $resultat->nombre(EtatElement::Appliquee));
        $candidature = $this->candidature('Acme Exemple');
        self::assertInstanceOf(Candidature::class, $candidature);
        self::assertSame(StatutCandidature::Envoyee, $candidature->getStatut());
        self::assertSame('2026-12-27', $candidature->getRelancePrevue()?->format('Y-m-d'));
        self::assertCount(1, $candidature->getEchanges());
        self::assertStringContainsString('Candidature ajoutée au suivi', $candidature->getEchanges()->first()->getTexte());
        $relue = $this->relire($id);
        self::assertSame(EtatProposition::Appliquee, $relue->getEtat());
        self::assertNotNull($relue->getTraiteLe());
    }

    public function testUneSecondeApplicationEstRefusee(): void
    {
        $id = $this->proposerAcme();
        $this->appliquer($id);

        try {
            $this->appliquer($id);
            self::fail('Une proposition ne s\'applique qu\'une fois.');
        } catch (ErreurMcp $e) {
            self::assertStringContainsString('déjà été traitée', $e->getMessage());
        }
        self::assertSame(1, $this->em->getRepository(Candidature::class)->count([]));
    }

    public function testLeMemeObjetAppliqueDeuxFoisDeSuiteEstRefuse(): void
    {
        $proposition = $this->relire($this->proposerAcme());
        $this->appliqueur()->appliquer($proposition);

        $this->expectException(ErreurMcp::class);
        $this->appliqueur()->appliquer($proposition);
    }

    public function testApplicationPartielleDUnePropositionGroupee(): void
    {
        $this->profilCamille();
        $reponse = $this->json($this->service(OutilsProfil::class)->proposerModificationProfil(
            titre: 'Architecte IA',
            accroche: 'Accroche refusée.',
            competences_a_ajouter: ['Symfony'],
        ));
        $id = (int) $reponse['proposition_id'];
        self::assertCount(3, $this->relire($id)->getElements());

        $resultat = $this->appliquer($id, [0, 2]);

        self::assertSame([EtatElement::Appliquee, EtatElement::Ecarte, EtatElement::Appliquee], array_column($resultat->lignes, 'etat'));
        $profil = $this->profil();
        self::assertSame('Architecte IA', $profil->getTitre());
        self::assertSame('Développeuse back-end.', $profil->getResume());
        self::assertContains('Symfony', $profil->getCompetences());
        self::assertSame(['appliquee', 'ecarte', 'appliquee'], array_column($this->relire($id)->getElements(), 'etat'));
    }

    public function testPositionInconnueOuSelectionVideNeTouchePasLaProposition(): void
    {
        $id = $this->proposerAcme();

        foreach ([[7], []] as $positions) {
            try {
                $this->appliquer($id, $positions);
                self::fail('Une sélection invalide doit être refusée.');
            } catch (ErreurMcp) {
                // attendu
            }
        }

        self::assertSame(EtatProposition::EnAttente, $this->relire($id)->getEtat());
        self::assertNull($this->candidature('Acme Exemple'));
    }

    public function testAnnulationNeChangeRienEtFermeLaProposition(): void
    {
        $id = $this->proposerAcme();

        $this->appliqueur()->annuler($this->relire($id));

        self::assertNull($this->candidature('Acme Exemple'));
        $relue = $this->relire($id);
        self::assertSame(EtatProposition::Annulee, $relue->getEtat());
        self::assertNotNull($relue->getTraiteLe());
        $this->expectException(ErreurMcp::class);
        $this->appliqueur()->appliquer($relue);
    }

    public function testUnElementDevenuImpossibleEstEnEchecSansBloquerLaProposition(): void
    {
        $candidature = $this->candidatureAcme();
        $reponse = $this->json($this->service(OutilsSuiviEcriture::class)->proposerEchange((int) $candidature->getId(), 'Appel reçu.'));
        $this->service(MiseAJourCandidature::class)->supprimer($this->candidature('Acme Exemple'));

        $resultat = $this->appliquer((int) $reponse['proposition_id']);

        self::assertSame(1, $resultat->nombre(EtatElement::Echec));
        self::assertStringContainsString('n\'existe plus', (string) $resultat->lignes[0]['message']);
        self::assertSame(EtatProposition::Appliquee, $this->relire((int) $reponse['proposition_id'])->getEtat());
    }

    public function testRechercheEchangeEtMiseAJourSontApplicables(): void
    {
        $candidature = $this->candidatureAcme();
        $recherche = $this->rechercheRemote();
        $idCandidature = (int) $candidature->getId();
        $suivi = $this->service(OutilsSuiviEcriture::class);
        $ids = [
            (int) $this->json($this->service(OutilsRecherche::class)->proposerRecherche(id: $recherche->getId(), active: false))['proposition_id'],
            (int) $this->json($suivi->proposerEchange($idCandidature, 'Entretien fixé au 30.'))['proposition_id'],
            (int) $this->json($suivi->proposerMiseAJourCandidature(id: $idCandidature, statut: StatutCandidature::EntretienRh))['proposition_id'],
        ];

        foreach ($ids as $id) {
            self::assertSame(1, $this->appliquer($id)->nombre(EtatElement::Appliquee));
        }

        $this->em->clear();
        self::assertFalse($this->em->getRepository(Recherche::class)->findAll()[0]->isActive());
        $suivie = $this->candidature('Acme Exemple');
        self::assertSame(StatutCandidature::EntretienRh, $suivie?->getStatut());
        self::assertCount(3, $suivie->getEchanges(), 'création, échange noté et changement de statut');
    }

    public function testUnMetierProposeNExisteQuApresConfirmationEtEstApplique(): void
    {
        $this->profilCamille();
        $id = (int) $this->json($this->service(OutilsBibliotheque::class)->proposerMetier('  Architecte   IA '))['proposition_id'];
        self::assertSame(0, $this->em->getRepository(Metier::class)->count([]), 'rien n\'est créé avant la confirmation');

        $resultat = $this->appliquer($id);

        // Aucun fournisseur d'IA n'est choisi : le métier est créé, seule la génération de son CV de base est signalée à refaire.
        self::assertSame(EtatElement::Appliquee, $resultat->lignes[0]['etat']);
        self::assertStringContainsString('Architecte IA', (string) $resultat->lignes[0]['message']);
        $this->em->clear();
        $metiers = $this->em->getRepository(Metier::class)->findAll();
        self::assertCount(1, $metiers);
        self::assertSame('Architecte IA', $metiers[0]->getLibelle());
        self::assertSame(EtatProposition::Appliquee, $this->relire($id)->getEtat());
        $this->expectException(ErreurMcp::class);
        $this->appliquer($id);
    }
}
