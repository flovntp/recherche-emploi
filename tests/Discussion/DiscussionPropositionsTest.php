<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Candidature\Candidature;
use App\Candidature\StatutCandidature;
use App\Mcp\ContexteMcp;
use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Profil\Profil;

/** La confirmation est garantie par construction : l'IA dépose, seule l'appli applique, au clic de l'utilisateur. */
final class DiscussionPropositionsTest extends BaseDiscussionTestCase
{
    private function proposerAcme(): void
    {
        $this->monter(fn () => $this->service(OutilsSuiviEcriture::class)->proposerCandidature(
            entreprise: 'Acme Exemple',
            poste: 'Architecte IA',
            statut: StatutCandidature::Envoyee,
            date_envoi: '2026-12-20',
        ), 'Je propose d\'ajouter Acme Exemple : confirmez dans la carte.');
        $this->discussion->envoyer('Ajoute une candidature chez Acme Exemple, envoyée le 20 décembre.');
    }

    private function nombreCandidatures(): int
    {
        $this->em->clear();

        return $this->em->getRepository(Candidature::class)->count([]);
    }

    private function etat(int $id): EtatProposition
    {
        $this->em->clear();

        return $this->em->find(PropositionEcriture::class, $id)->getEtat();
    }

    public function testLaPropositionApparaitDansLeFilSansRienModifier(): void
    {
        $this->proposerAcme();

        self::assertSame(['utilisateur', 'assistant', 'proposition'], $this->roles());
        self::assertSame(0, $this->nombreCandidatures(), 'rien n\'est écrit avant « Confirmer »');
        $vue = $this->panneau->donnees()['lignes'][2]['vue'];
        self::assertSame('attente', $vue->statut);
        self::assertStringContainsString('Acme Exemple', $vue->elements[0]['titre']);
        self::assertTrue($vue->elements[0]['creation']);
    }

    public function testLaCandidatureAcmeExempleEstCreeSeulementApresConfirmation(): void
    {
        $this->proposerAcme();
        $id = $this->numeroProposition();

        $this->decision->confirmer($id, []);

        self::assertSame(1, $this->nombreCandidatures());
        self::assertSame(EtatProposition::Appliquee, $this->etat($id));
        $vue = $this->panneau->donnees()['lignes'][2]['vue'];
        self::assertSame('note', $vue->statut, 'la carte se fige sur « Noté »');
        self::assertSame(1, $vue->nombreNotes());
        self::assertSame('suivi', $vue->lien[0]);
    }

    public function testAnnulerNeChangeRienEtFigeLaCarte(): void
    {
        $this->proposerAcme();
        $id = $this->numeroProposition();

        $this->decision->annuler($id);

        self::assertSame(0, $this->nombreCandidatures());
        self::assertSame(EtatProposition::Annulee, $this->etat($id));
        self::assertSame('annule', $this->panneau->donnees()['lignes'][2]['vue']->statut);
    }

    public function testUneSecondeConfirmationEstRefuseeEtSignalee(): void
    {
        $this->proposerAcme();
        $id = $this->numeroProposition();
        $this->decision->confirmer($id, []);

        $this->decision->confirmer($id, []);
        $this->decision->annuler($id);

        self::assertSame(1, $this->nombreCandidatures());
        self::assertSame(EtatProposition::Appliquee, $this->etat($id));
        self::assertSame(['information', 'information'], array_slice($this->roles(), -2));
        self::assertStringContainsString('déjà été traitée', $this->historique->messages()[3]->getTexte());
    }

    public function testDesElementsDecochesNeSontPasApplique(): void
    {
        $profil = $this->profilCamille();
        $resume = $profil->getResume();
        $this->monter(fn () => $this->service(OutilsProfil::class)->proposerModificationProfil(
            titre: 'Architecte IA',
            accroche: 'Accroche refusée.',
            competences_a_ajouter: ['Symfony'],
        ));
        $this->discussion->envoyer('Mets à jour mon profil.');
        $id = $this->numeroProposition();

        $this->decision->confirmer($id, [0, 2]);

        $this->em->clear();
        $apres = $this->em->find(Profil::class, Profil::ID_UNIQUE);
        self::assertSame('Architecte IA', $apres->getTitre());
        self::assertSame($resume, $apres->getResume(), 'l\'accroche décochée n\'est pas notée');
        $vue = $this->panneau->donnees()['lignes'][2]['vue'];
        self::assertSame(['appliquee', 'ecarte', 'appliquee'], array_column($vue->elements, 'etat'));
    }

    public function testAucuneCaseCocheeNeConfirmeRien(): void
    {
        $this->profilCamille();
        $this->monter(fn () => $this->service(OutilsProfil::class)->proposerModificationProfil(titre: 'Architecte IA', accroche: 'Autre accroche.'));
        $this->discussion->envoyer('Mets à jour mon profil.');
        $id = $this->numeroProposition();

        $this->decision->confirmer($id, []);

        self::assertSame(EtatProposition::EnAttente, $this->etat($id));
        self::assertSame('information', $this->roles()[count($this->roles()) - 1]);
    }

    public function testUnePropositionAbsenteDuFilNePeutPasEtreDecidee(): void
    {
        $this->monter();
        $this->service(ContexteMcp::class)->definirOrigine('mcp-http');
        $this->service(OutilsSuiviEcriture::class)->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', statut: StatutCandidature::AEnvoyer);
        $this->em->clear();
        $id = (int) $this->em->getRepository(PropositionEcriture::class)->findAll()[0]->getId();

        $this->decision->confirmer($id, []);

        self::assertSame(0, $this->nombreCandidatures());
        self::assertSame(EtatProposition::EnAttente, $this->etat($id));
    }

    public function testNouvelleDiscussionOuvreUnFilVideEtNeDefaitPasCeQuiEstNote(): void
    {
        $this->proposerAcme();
        $this->decision->confirmer($this->numeroProposition(), []);
        $ancienne = $this->idCourante();

        $this->discussion->nouvelle();

        self::assertSame([], $this->historique->messages());
        self::assertNull($this->historique->session());
        self::assertSame(1, $this->nombreCandidatures());
        self::assertContains('proposition', $this->rolesDe($ancienne), 'l\'ancien fil est gardé');
    }
}
