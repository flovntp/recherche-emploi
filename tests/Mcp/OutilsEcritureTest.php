<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Candidature\StatutCandidature;
use App\Mcp\ContexteMcp;
use App\Mcp\Outil\OutilsBibliotheque;
use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Outil\OutilsRecherche;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\DeposeurProposition;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\ReponseOutil;
use Mcp\Server\Exception\ToolCallException;

/** Chaque outil d'écriture dépose une proposition en attente et ne change RIEN dans les données. */
final class OutilsEcritureTest extends BaseMcpTestCase
{
    /**
     * @param array<string, mixed> $reponse
     */
    private function verifierProposition(array $reponse, int $elements): PropositionEcriture
    {
        self::assertSame('en_attente', $reponse['etat']);
        self::assertStringContainsString('en attente de confirmation dans l\'appli', $reponse['message']);
        self::assertNotEmpty($reponse['je_vais_noter']);
        $proposition = $this->proposition($reponse);
        self::assertSame(EtatProposition::EnAttente, $proposition->getEtat());
        self::assertCount($elements, $proposition->getElements());
        self::assertNull($proposition->getTraiteLe());
        self::assertSame(ContexteMcp::ORIGINE_STDIO, $proposition->getOrigine());

        return $proposition;
    }

    public function testModificationDuProfilEstUneProposition(): void
    {
        $this->profilCamille();
        $avant = $this->instantane();

        $sortie = $this->service(OutilsProfil::class)->proposerModificationProfil(
            titre: 'Architecte IA',
            accroche: 'Nouvelle accroche.',
            competences_a_ajouter: ['Symfony'],
            competences_a_retirer: ['Doctrine'],
            langues: [['langue' => 'Anglais', 'niveau' => 'courant']],
            experience: ['poste' => 'Lead technique', 'entreprise' => 'Globex Exemple'],
        );
        $reponse = $this->json($sortie);

        $proposition = $this->verifierProposition($reponse, 5);
        self::assertSame($avant, $this->instantane());
        self::assertContains('   - Titre : Développeuse PHP → Architecte IA', $reponse['je_vais_noter']);
        self::assertSame(1, $this->nombrePropositions());
        self::assertSame('Développeuse PHP', $proposition->getElements()[0]['changements'][0]['avant']);
    }

    public function testModificationDuProfilSansChangementEstRefusee(): void
    {
        $this->profilCamille();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Aucun changement');
        try {
            $this->service(OutilsProfil::class)->proposerModificationProfil(titre: 'Développeuse PHP');
        } finally {
            self::assertSame(0, $this->nombrePropositions());
        }
    }

    public function testTropDePropositionsEnAttenteSontRefusees(): void
    {
        $outil = $this->service(OutilsProfil::class);
        for ($i = 0; $i < DeposeurProposition::MAX_EN_ATTENTE; ++$i) {
            $outil->proposerModificationProfil(titre: 'Architecte IA '.$i);
        }

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('attendent déjà une confirmation');
        try {
            $outil->proposerModificationProfil(titre: 'Une de trop');
        } finally {
            self::assertSame(DeposeurProposition::MAX_EN_ATTENTE, $this->nombrePropositions());
        }
    }

    public function testProfilVideNeCreeAucuneLigneProfil(): void
    {
        $this->service(OutilsProfil::class)->proposerModificationProfil(titre: 'Architecte IA');

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM profil'));
    }

    public function testRechercheEstProposeeSansEtreCreee(): void
    {
        $existante = $this->rechercheRemote();
        $avant = $this->instantane();
        $outil = $this->service(OutilsRecherche::class);

        $creation = $this->json($outil->proposerRecherche(intitules: ['Développeur PHP'], remote: false, ville: 'Exempleville', rayon_km: 30));
        $modification = $this->json($outil->proposerRecherche(id: $existante->getId(), active: false));

        $this->verifierProposition($creation, 1);
        $this->verifierProposition($modification, 1);
        self::assertSame($avant, $this->instantane());
        self::assertSame(2, $this->nombrePropositions());
    }

    public function testRechercheInvalideEstRefuseeAvecUnMessageExplicite(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('ville');

        $this->service(OutilsRecherche::class)->proposerRecherche(intitules: ['Développeur PHP'], remote: false);
    }

    public function testCandidatureEstProposeeSansEtreCreee(): void
    {
        $avant = $this->instantane();

        $reponse = $this->json($this->service(OutilsSuiviEcriture::class)->proposerCandidature(
            entreprise: 'Acme Exemple',
            poste: 'Architecte IA',
            statut: StatutCandidature::Envoyee,
            date_envoi: '2026-12-20',
            lien_offre: 'https://exemple.test/offres/1',
        ));

        $this->verifierProposition($reponse, 1);
        self::assertSame($avant, $this->instantane());
        self::assertContains('   - Entreprise : (vide) → Acme Exemple', $reponse['je_vais_noter']);
    }

    public function testMiseAJourEtEchangeSontDesPropositions(): void
    {
        $candidature = $this->candidatureAcme();
        $id = $candidature->getId();
        $avant = $this->instantane();
        $outil = $this->service(OutilsSuiviEcriture::class);

        $miseAJour = $this->json($outil->proposerMiseAJourCandidature(id: $id, statut: StatutCandidature::EntretienRh, notes: 'Appel prévu.'));
        $echange = $this->json($outil->proposerEchange($id, 'Mail de réponse reçu.'));

        $this->verifierProposition($miseAJour, 1);
        $this->verifierProposition($echange, 1);
        self::assertSame($avant, $this->instantane());
        self::assertContains('   - Statut : À envoyer → Entretien RH', $miseAJour['je_vais_noter']);
    }

    public function testMiseAJourDeLaMemeValeurEstRefusee(): void
    {
        $candidature = $this->candidatureAcme();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Aucun changement');

        $this->service(OutilsSuiviEcriture::class)->proposerMiseAJourCandidature(id: $candidature->getId(), statut: StatutCandidature::AEnvoyer);
    }

    public function testDateInvalideEtCandidatureInconnueDonnentDesErreursExplicites(): void
    {
        $outil = $this->service(OutilsSuiviEcriture::class);
        try {
            $outil->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', date_envoi: '24/12/2026');
            self::fail('Une date invalide doit être refusée.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('date_envoi', $e->getMessage());
            self::assertStringContainsString('AAAA-MM-JJ', $e->getMessage());
        }
        try {
            $outil->proposerEchange(999, 'Texte.');
            self::fail('Une candidature inconnue doit être refusée.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('introuvable', $e->getMessage());
        }
        self::assertSame(0, $this->nombrePropositions());
    }

    public function testMetierEstProposeSansEtreCree(): void
    {
        $avant = $this->instantane();

        $reponse = $this->json($this->service(OutilsBibliotheque::class)->proposerMetier('  Architecte   IA '));

        $proposition = $this->verifierProposition($reponse, 1);
        self::assertSame($avant, $this->instantane());
        self::assertSame('Architecte IA', $proposition->getElements()[0]['donnees']['libelle']);
    }

    public function testUneErreurInattendueNeMontreAucunDetail(): void
    {
        $reponse = $this->service(ReponseOutil::class);

        try {
            $reponse->executer(static fn (): string => throw new \LogicException('détail interne confidentiel'));
            self::fail('Une erreur inattendue doit devenir une erreur d\'outil.');
        } catch (ToolCallException $e) {
            self::assertSame(ReponseOutil::ERREUR_INATTENDUE, $e->getMessage());
        }
    }
}
