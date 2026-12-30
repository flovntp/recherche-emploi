<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

/** R4 à R7 : CV adapté, croix « Ne plus parler de… », « Nouvelle discussion », conversations vides jamais gardées. */
final class ConversationCvRetraitNouvelleTest extends BaseContexteOffreTestCase
{
    private function contexteNeuf(): bool
    {
        return (bool) $this->em()->getConnection()->fetchOne('SELECT contexte_neuf FROM discussion_session ORDER BY rang DESC, id DESC LIMIT 1');
    }

    private function nombreDeMessagesCourante(): int
    {
        return count($this->historique()->messages());
    }

    // R4

    public function testUnCvAdapteOuvreLaConversationDeSonOffreEtLeRetient(): void
    {
        $this->ecrire('Question libre.');
        $generale = $this->idCourante();

        $this->poserContexte();

        self::assertNotSame($generale, $this->idCourante());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertSame(0, $this->nombreDeMessagesCourante());
    }

    public function testUnCvAdapteRepreneLaConversationDeLOffreQuiAdejaUnFil(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $offre = $this->idCourante();
        $this->poserSujet('page:profil');

        $this->poserContexte();

        self::assertSame($offre, $this->idCourante());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertSame('Message sur Acme.', $this->historique()->messages()[0]->getTexte());
    }

    public function testReposerLeMemeCvOuLeMemeSujetNeRendPasLeContexteNeuf(): void
    {
        $this->poserContexte();
        self::assertTrue($this->contexteNeuf(), 'à la pose, rien n\'est parti vers l\'IA');
        $this->ecrire();
        self::assertFalse($this->contexteNeuf());

        $this->poserContexte();
        self::assertFalse($this->contexteNeuf(), 'même CV');
        $this->poserSujet('offre:'.$this->offre->getId());
        self::assertFalse($this->contexteNeuf(), 'même offre');
    }

    public function testPoserLOffreApresSonCvGardeLeCvChoisiEtNeRepartPasDeZero(): void
    {
        $this->poserContexte();
        $this->ecrire();
        $conversation = $this->idCourante();

        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Suite.');

        self::assertSame($conversation, $this->idCourante());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertFalse($this->contientLeBloc(1));
    }

    // R5

    public function testLaCroixSurUnePageRetireLeSujetSurPlaceEtGardeLeFil(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire('Question sur le profil.');
        $conversation = $this->idCourante();

        $this->retirerContexte();

        self::assertSame($conversation, $this->idCourante());
        self::assertNull($this->sujetEnBase());
        self::assertSame(1, $this->nombreDeConversations(), 'aucune conversation en plus');
        self::assertSame('Question sur le profil.', $this->historique()->messages()[0]->getTexte());
    }

    public function testLaCroixSurUneCandidatureAvecDesMessagesRangeLaConversationEtOuvreUneGeneraleVide(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');
        $this->poserSujet('candidature:'.$candidature->getId());
        $this->ecrire('Message sur la candidature.');
        $rangee = $this->idCourante();

        $this->retirerContexte();

        self::assertNotSame($rangee, $this->idCourante());
        self::assertNull($this->sujetEnBase());
        self::assertSame(0, $this->nombreDeMessagesCourante());
        self::assertSame('candidature:'.$candidature->getId(), $this->sujetDe($rangee));
        self::assertNotSame([], $this->textesDe($rangee));
    }

    public function testLaCroixSurUneOffreSansMessageRendLaConversationGenerale(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $conversation = $this->idCourante();

        $this->retirerContexte();

        self::assertSame($conversation, $this->idCourante());
        self::assertNull($this->sujetEnBase());
        self::assertSame(1, $this->nombreDeConversations());
    }

    public function testLaCroixSurUneOffreAvecCvAdapteLaisseUneGeneraleSansCv(): void
    {
        $this->poserContexte();
        $this->ecrire();

        $this->retirerContexte();

        self::assertNull($this->etatContexte()['variante_id']);
        self::assertNull($this->etatContexte()['contexte_envoye']);
    }

    // R6

    public function testNouvelleDiscussionRangeLAncienneEtOuvreUneVideSurLeMemeSujet(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $ancienne = $this->idCourante();

        $this->nouvelleDiscussion();

        self::assertResponseStatusCodeSame(303);
        self::assertNotSame($ancienne, $this->idCourante());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertSame(0, $this->nombreDeMessagesCourante());
        self::assertSame(['Message sur Acme.'], array_slice($this->textesDe($ancienne), 0, 1));
        self::assertNull($this->claude()->sessions[0]);
        $this->ecrire('Et maintenant ?');
        self::assertNull($this->claude()->sessions[1], 'la nouvelle conversation n\'a pas la session de Claude de l\'ancienne');
    }

    public function testNouvelleDiscussionDepuisUneConversationVideNeChangeRien(): void
    {
        $this->poserSujet('page:profil');
        $conversation = $this->idCourante();

        $this->nouvelleDiscussion();
        $this->nouvelleDiscussion();

        self::assertSame($conversation, $this->idCourante());
        self::assertSame(1, $this->nombreDeConversations());
    }

    public function testNouvelleDiscussionGardeLeSujetDUnePage(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire('Question sur le profil.');

        $this->nouvelleDiscussion();

        self::assertSame('page:profil', $this->sujetEnBase());
        self::assertSame(2, $this->nombreDeConversations());
    }

    // R7

    public function testUneConversationVideEstSupprimeeDesQuUneAutreDevientCourante(): void
    {
        $this->ecrire('Question libre.');
        $avecFil = $this->idCourante();
        $this->poserSujet('offre:'.$this->offre->getId());
        $vide = $this->idCourante();
        self::assertSame(2, $this->nombreDeConversations());

        $this->ouvrirConversation($avecFil);

        self::assertSame($avecFil, $this->idCourante());
        self::assertSame(1, $this->nombreDeConversations());
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM discussion_session WHERE id = ?', [$vide]));
    }

    public function testOuvrirUneConversationLuiDonneLeRangLePlusGrand(): void
    {
        $ancienne = $this->conversationAvecEchange('Relances Acme Exemple', 1);
        $recente = $this->conversationAvecEchange('Profil de Camille', 2);

        $this->ouvrirConversation($ancienne);

        self::assertSame($ancienne, $this->idCourante());
        self::assertGreaterThan((int) $this->em()->getConnection()->fetchOne('SELECT rang FROM discussion_session WHERE id = ?', [$recente]), (int) $this->ligneCourante()['rang']);
    }
}
