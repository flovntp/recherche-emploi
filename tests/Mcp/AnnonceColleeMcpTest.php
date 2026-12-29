<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Mcp\Application\AppliqueurPropositions;
use App\Mcp\Application\ResultatApplication;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\EtatElement;
use App\Mcp\Proposition\PropositionEcriture;
use App\Offre\Offre;
use Mcp\Server\Exception\ToolCallException;

/** Les outils proposer_candidature et proposer_mise_a_jour_candidature acceptent le texte d'une annonce collée. */
final class AnnonceColleeMcpTest extends BaseMcpTestCase
{
    private const LIEN = 'https://www.linkedin.com/jobs/view/1234567890';
    private const MOT_FINAL = 'Zorglubine';

    private static function annonce(): string
    {
        return str_repeat('Vous concevez des solutions d\'IA pour des clients fictifs. ', 25).self::MOT_FINAL;
    }

    private function outil(): OutilsSuiviEcriture
    {
        return $this->service(OutilsSuiviEcriture::class);
    }

    /** @return array<string, mixed> */
    private function proposerCreation(string $annonce): array
    {
        return $this->json($this->outil()->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', lien_offre: self::LIEN, annonce: $annonce));
    }

    private function appliquer(int $idProposition): ResultatApplication
    {
        $this->em->clear();

        return $this->service(AppliqueurPropositions::class)->appliquer($this->em->find(PropositionEcriture::class, $idProposition));
    }

    private function candidatureSuivie(string $entreprise, ?string $annonce): Candidature
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = $entreprise;
        $donnees->intitule = 'Architecte IA';
        $donnees->lien = self::LIEN;
        $donnees->annonce = $annonce;

        return $this->service(MiseAJourCandidature::class)->creer($donnees);
    }

    /** @return list<Candidature> */
    private function candidatures(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Candidature::class)->findBy([], ['id' => 'ASC']);
    }

    private function nombreOffres(): int
    {
        return $this->em->getRepository(Offre::class)->count([]);
    }

    public function testLaPropositionGardeLeTexteEntierDeLAnnonce(): void
    {
        $reponse = $this->proposerCreation(self::annonce());

        $elements = $this->proposition($reponse)->getElements();

        self::assertStringContainsString(self::annonce(), json_encode($elements, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));
    }

    public function testLeChangementAfficheLeNombreDeCaracteresSansRecopierLeTexte(): void
    {
        $annonce = self::annonce();

        $reponse = $this->proposerCreation($annonce);

        $lignes = implode("\n", $reponse['je_vais_noter']);
        self::assertStringContainsString(sprintf('texte de l\'annonce (%d caractères)', mb_strlen($annonce)), $lignes);
        self::assertStringNotContainsString(self::MOT_FINAL, $lignes);
    }

    public function testProposerNeCreeNiOffreNiCandidature(): void
    {
        $avant = $this->instantane();

        $this->proposerCreation(self::annonce());

        self::assertSame($avant, $this->instantane());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testUneAnnonceEtUneOffreDeLaVeilleEnMemeTempsSontRefusees(): void
    {
        [$offre] = $this->offresEnregistrees(1);

        try {
            $this->outil()->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', offre_id: $offre->getId(), annonce: self::annonce());
            self::fail('annonce et offre_id sont exclusifs.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('annonce', $e->getMessage());
            self::assertStringContainsString('offre_id', $e->getMessage());
        }

        self::assertSame(0, $this->nombrePropositions());
    }

    public function testUneAnnonceDePlusDeVingtMilleCaracteresEstRefusee(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('annonce');

        $this->outil()->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', annonce: str_repeat('a', 20001));
    }

    public function testUneCandidatureProposeeAvecUneAnnonceAppliqueeLieUneOffreAjouteeALaMain(): void
    {
        $reponse = $this->proposerCreation(self::annonce());

        $resultat = $this->appliquer((int) $reponse['proposition_id']);

        self::assertSame(1, $resultat->nombre(EtatElement::Appliquee));
        [$candidature] = $this->candidatures();
        $offre = $candidature->getOffre();
        self::assertTrue($offre->estAjouteeALaMain());
        self::assertStringContainsString(self::MOT_FINAL, (string) $offre->getTexteComplet());
        self::assertSame(self::LIEN, $offre->getLiens()->first()->getUrl());
    }

    public function testLeContratEtLeSalaireProposesSontGardesSurLOffreCreeeAvecLAnnonce(): void
    {
        $reponse = $this->json($this->outil()->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', lien_offre: self::LIEN, annonce: self::annonce(), contrat: 'Freelance', salaire: '510 €/jour'));

        $this->appliquer((int) $reponse['proposition_id']);

        [$candidature] = $this->candidatures();
        self::assertSame('Freelance', $candidature->getOffre()->getContrat());
        self::assertSame('510 €/jour', $candidature->getOffre()->getSalaireTexte());
    }

    public function testUneMiseAJourAvecUneAnnonceLieUneOffreALaCandidatureExistante(): void
    {
        $id = (int) $this->candidatureAcme()->getId();

        $reponse = $this->json($this->outil()->proposerMiseAJourCandidature(id: $id, annonce: self::annonce()));

        self::assertContains(sprintf('   - Annonce : (vide) → texte de l\'annonce (%d caractères)', mb_strlen(self::annonce())), $reponse['je_vais_noter']);
        $this->appliquer((int) $reponse['proposition_id']);
        [$candidature] = $this->candidatures();
        self::assertTrue($candidature->getOffre()->estAjouteeALaMain());
        self::assertSame('Acme Exemple', $candidature->getOffre()->getEntreprise());
        self::assertSame($id, $candidature->getId());
    }

    public function testLeContratSansAnnonceEstRefuseALaCreation(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('annonce');

        $this->outil()->proposerCandidature(entreprise: 'Acme Exemple', poste: 'Architecte IA', contrat: 'Freelance');
    }

    public function testLeSalaireSansAnnonceEstRefuseALaMiseAJour(): void
    {
        $id = (int) $this->candidatureAcme()->getId();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('annonce');

        $this->outil()->proposerMiseAJourCandidature(id: $id, salaire: '510 €/jour');
    }

    public function testUneAnnonceDejaSuivieEstRefuseeDesLaProposition(): void
    {
        $this->candidatureSuivie('Acme Exemple', self::annonce());
        $avant = $this->nombrePropositions();

        try {
            $this->proposerCreation(self::annonce());
            self::fail('Cette offre est déjà suivie.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('déjà', $e->getMessage());
        }

        self::assertSame($avant, $this->nombrePropositions());
    }

    public function testUneOffreDejaSuivieFaitEchouerLElementSansRienChanger(): void
    {
        $premiere = $this->proposerCreation(self::annonce());
        $seconde = $this->proposerCreation(self::annonce());
        $this->appliquer((int) $premiere['proposition_id']);

        $resultat = $this->appliquer((int) $seconde['proposition_id']);

        self::assertSame(1, $resultat->nombre(EtatElement::Echec));
        self::assertCount(1, $this->candidatures());
        self::assertSame(1, $this->nombreOffres());
    }

    public function testUneMiseAJourSurUneOffreDejaSuivieEchoueEtLaCandidatureResteTelleQuelle(): void
    {
        $autre = $this->candidatureAcme();
        $proposition = $this->json($this->outil()->proposerMiseAJourCandidature(id: (int) $autre->getId(), annonce: self::annonce(), notes: 'Notes à ne pas garder.'));
        $this->candidatureSuivie('Acme Exemple', self::annonce());

        $resultat = $this->appliquer((int) $proposition['proposition_id']);

        self::assertSame(1, $resultat->nombre(EtatElement::Echec));
        $relue = $this->em->find(Candidature::class, $autre->getId());
        self::assertNull($relue->getOffre());
        self::assertNull($relue->getNotes());
        self::assertSame(1, $this->nombreOffres());
    }
}
