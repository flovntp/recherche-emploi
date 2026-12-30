<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\StatutCandidature;
use App\Discussion\PageDiscussion;

/** Ce que l'IA reçoit pour un sujet : offre (dernier CV adapté), candidature, page ; une fois par session, jamais enregistré. */
final class SujetEnvoiTest extends BaseContexteOffreTestCase
{
    private const NOTE = 'Note privée fictive';
    private const CONTACT = 'Jean Recruteur <jean@exemple.test>';

    /** @return array<string, mixed> le JSON du bloc de cette balise reçu au tour $tour */
    private function blocDe(string $balise, int $tour): array
    {
        $texte = $this->recu($tour);
        $ouverture = '<'.$balise.'>';
        $debut = strpos($texte, $ouverture);
        $fin = strrpos($texte, '</'.$balise.'>');
        self::assertNotFalse($debut, 'le bloc '.$balise.' est présent');
        self::assertNotFalse($fin);
        $donnees = json_decode(substr($texte, $debut + strlen($ouverture), $fin - $debut - strlen($ouverture)), true);
        self::assertIsArray($donnees);

        return $donnees;
    }

    private function aLeBloc(string $balise, int $tour): bool
    {
        return str_contains($this->recu($tour), '<'.$balise.'>');
    }

    private function candidatureSansOffre(): Candidature
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = 'Globex';
        $donnees->intitule = 'Architecte IA';
        $donnees->statut = StatutCandidature::Envoyee;
        $donnees->lien = 'https://exemple.test/annonce/9';
        $donnees->notes = self::NOTE;
        $donnees->contact = self::CONTACT;
        $candidature = static::getContainer()->get(MiseAJourCandidature::class)->creer($donnees);
        $candidature->ajouterEchange('Appel fictif avec le recruteur', new \DateTimeImmutable('2026-12-28 10:00:00'));
        $this->em()->flush();

        return $candidature;
    }

    public function testUneOffreAvecCvAdapteEnvoieOffreCvLettreEtInstructions(): void
    {
        $this->avecConcordance($this->offre);
        $this->poserSujet('offre:'.$this->offre->getId());

        $this->ecrire();

        $bloc = $this->bloc(0);
        foreach (['offre', 'concordance', 'cv_adapte', 'lettre', 'instructions_du_candidat'] as $cle) {
            self::assertArrayHasKey($cle, $bloc);
        }
        self::assertStringContainsString('Ma lettre fictive pour Acme.', $this->texteDuBloc(0));
    }

    public function testUneOffreSansCvAdapteEnvoieOffreEtConcordanceSeulement(): void
    {
        $globex = $this->offreAvecAnnonce('Architecte IA', 'Globex', '2', 'Vous concevez des agents chez Globex.');
        $this->avecConcordance($globex);
        $this->poserSujet('offre:'.$globex->getId());

        $this->ecrire();

        $bloc = $this->bloc(0);
        self::assertArrayHasKey('offre', $bloc);
        self::assertArrayHasKey('concordance', $bloc);
        foreach (['cv_adapte', 'lettre', 'instructions_du_candidat'] as $cle) {
            self::assertArrayNotHasKey($cle, $bloc);
        }
    }

    public function testLeDernierCvAdapteEstPrisAuMomentDeLEnvoiMemeCreeApresLaPose(): void
    {
        $globex = $this->offreAvecAnnonce('Architecte IA', 'Globex', '2', 'Vous concevez des agents chez Globex.');
        $this->poserSujet('offre:'.$globex->getId());
        $this->varianteDe($globex, "Madame, Monsieur,\n\nLettre créée après la pose.");

        $this->ecrire();

        self::assertStringContainsString('Lettre créée après la pose.', $this->texteDuBloc(0));
    }

    public function testUneCandidatureEnvoieNumeroEntrepriseIntituleEtStatut(): void
    {
        $candidature = $this->candidatureSansOffre();
        $this->poserSujet('candidature:'.$candidature->getId());

        $this->ecrire();

        $bloc = $this->blocDe('contexte_candidature', 0);
        self::assertSame($candidature->getId(), $bloc['numero_candidature']);
        self::assertSame('Globex', $bloc['entreprise']);
        self::assertSame('Architecte IA', $bloc['intitule']);
        self::assertArrayHasKey('statut', $bloc);
    }

    public function testUneCandidatureNEnvoieNiNotesNiContactNiEchanges(): void
    {
        $this->poserSujet('candidature:'.$this->candidatureSansOffre()->getId());

        $this->ecrire();

        foreach ([self::NOTE, 'Jean Recruteur', 'jean@exemple.test', 'Appel fictif avec le recruteur'] as $interdit) {
            self::assertStringNotContainsString($interdit, $this->recu(0));
        }
    }

    public function testUnePageEnvoieSonLibelle(): void
    {
        $this->poserSujet('page:profil');

        $this->ecrire();

        $recu = $this->recu(0);
        self::assertStringContainsString('<contexte_page>', $recu);
        self::assertStringContainsString('« '.PageDiscussion::from('profil')->libelle().' »', $recu);
    }

    public function testLeBlocDUnSujetNEstEnvoyeQuUneFois(): void
    {
        $this->poserSujet('page:profil');

        $this->ecrire();
        $this->ecrire('Et ensuite ?');

        self::assertFalse($this->aLeBloc('contexte_page', 1));
        self::assertSame('Et ensuite ?', $this->recu(1));
    }

    public function testLeBlocDUnSujetNEstPasEnregistreDansLeFil(): void
    {
        $this->poserSujet('page:profil');

        $this->ecrire('Bonjour');

        $enBase = implode("\n", $this->em()->getConnection()->fetchFirstColumn('SELECT texte FROM discussion_message'));
        self::assertStringNotContainsString('contexte_page', $enBase);
    }

    public function testPasserDUneOffreAUnePageEnvoieLeNouveauBlocSansLaPhraseDeRetrait(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire();

        $this->poserSujet('page:profil');
        $this->ecrire('Et cette page ?');

        self::assertTrue($this->aLeBloc('contexte_page', 1));
        self::assertStringNotContainsString(self::FIN_DU_CONTEXTE, $this->recu(1));
    }

    public function testPasserDUnePageAUneOffreEnvoieLeBlocOffre(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire();

        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Et cette offre ?');

        self::assertTrue($this->contientLeBloc(1));
        self::assertStringNotContainsString(self::FIN_DU_CONTEXTE, $this->recu(1));
    }

    public function testApresUnRetraitLeMessageSuivantPrevientQueLeSujetNEstPlusLe(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire();

        $this->retirerContexte();
        $this->ecrire('Parlons d\'autre chose.');

        self::assertStringStartsWith(self::FIN_DU_CONTEXTE, $this->recu(1));
    }

    public function testReposerLeMemeSujetNeRenvoiePasLeBloc(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire();

        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Suite.');

        self::assertFalse($this->contientLeBloc(1));
    }

    public function testUnSujetInconnuNEnvoieAucunBloc(): void
    {
        $this->poserSujet('page:pirate');

        $this->ecrire();

        self::assertFalse($this->aLeBloc('contexte_page', 0));
        self::assertFalse($this->contientLeBloc(0));
    }
}
