<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Candidature\Candidature;
use App\Offre\Offre;
use App\Tests\Support\FournisseurMcpFactice;

/** R2 et R3 : une conversation par offre ou candidature, reprise au retour ; une conversation générale pour les pages. */
final class ConversationParSujetTest extends BaseContexteOffreTestCase
{
    private function offreGlobex(): Offre
    {
        return $this->offreAvecAnnonce('Architecte IA', 'Globex', '2', 'Vous concevez des agents chez Globex.');
    }

    /** @return list<string> les textes du fil de la conversation courante */
    private function filCourant(): array
    {
        return array_map(static fn ($m): string => $m->getTexte(), $this->historique()->messages());
    }

    private function lierALOffre(Candidature $candidature): void
    {
        $this->em()->find(Candidature::class, $candidature->getId())?->lierOffre($this->em()->find(Offre::class, $this->offre->getId()), null);
        $this->em()->flush();
        $this->em()->clear();
    }

    public function testPoserUneAutreOffreOuvreUneConversationVide(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Parlons de l\'offre Acme.');
        $premiere = $this->idCourante();

        $this->poserSujet('offre:'.$this->offreGlobex()->getId());

        self::assertNotSame($premiere, $this->idCourante());
        self::assertSame([], $this->filCourant());
        self::assertSame(2, $this->nombreDeConversations());
    }

    public function testRevenirSurLOffreRepreneSonFilEtSaSessionDeClaude(): void
    {
        $this->claude()->sessionsDistinctes = true;
        $globex = $this->offreGlobex();
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $this->poserSujet('offre:'.$globex->getId());
        $this->ecrire('Message sur Globex.');

        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Suite sur Acme.');

        self::assertContains('Message sur Acme.', $this->filCourant());
        self::assertNotContains('Message sur Globex.', $this->filCourant());
        self::assertNull($this->claude()->sessions[1], 'Globex repart d\'une session neuve');
        self::assertSame(FournisseurMcpFactice::SESSION.'-1', $this->claude()->sessions[2], 'la session envoyée est celle d\'Acme');
        self::assertFalse($this->contientLeBloc(2), 'le contexte d\'Acme est déjà dans sa session');
    }

    public function testRevenirSurUneOffreSansMessageNeGardeAucuneConversationVide(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->poserSujet('offre:'.$this->offreGlobex()->getId());

        self::assertSame(1, $this->nombreDeConversations(), 'la conversation vide d\'Acme est supprimée dès qu\'une autre devient courante');
    }

    public function testUneCandidatureLieeAUneOffreEstLaConversationDeLOffre(): void
    {
        $candidature = $this->candidature($this->offre);
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $conversation = $this->idCourante();
        $this->poserSujet('page:profil');
        self::assertNotSame($conversation, $this->idCourante());

        $this->poserSujet('candidature:'.$candidature->getId());

        self::assertSame($conversation, $this->idCourante());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertContains('Message sur Acme.', $this->filCourant());
    }

    public function testUneCandidatureSansOffreAUneConversationAPart(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');

        $this->poserSujet('candidature:'.$candidature->getId());

        self::assertSame('candidature:'.$candidature->getId(), $this->sujetEnBase());
        self::assertSame([], $this->filCourant());
    }

    public function testLaConversationDeCandidatureEstReprisePuisPasseEnOffreQuandOnArriveParLaCandidature(): void
    {
        $candidature = $this->candidature(null);
        $this->poserSujet('candidature:'.$candidature->getId());
        $this->ecrire('Message sur la candidature.');
        $conversation = $this->idCourante();
        $this->poserSujet('page:suivi');
        $this->lierALOffre($candidature);

        $this->poserSujet('candidature:'.$candidature->getId());

        self::assertSame($conversation, $this->idCourante());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertContains('Message sur la candidature.', $this->filCourant());
    }

    public function testLaConversationDeCandidatureEstReprisePuisPasseEnOffreQuandOnArriveParLOffre(): void
    {
        $candidature = $this->candidature(null);
        $this->poserSujet('candidature:'.$candidature->getId());
        $this->ecrire('Message sur la candidature.');
        $conversation = $this->idCourante();
        $this->poserSujet('page:suivi');
        $this->lierALOffre($candidature);

        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertSame($conversation, $this->idCourante());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertContains('Message sur la candidature.', $this->filCourant());
    }

    public function testDUneOffreVersUnePageOuvreLaGeneraleVideEtUneAutrePageLaGardeAvecSonFil(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $offre = $this->idCourante();

        $this->poserSujet('page:profil');
        $generale = $this->idCourante();
        $this->ecrire('Question générale.');
        $this->poserSujet('page:suivi');

        self::assertNotSame($offre, $generale);
        self::assertSame($generale, $this->idCourante());
        self::assertSame('page:suivi', $this->sujetEnBase());
        self::assertSame(['Question générale.'], array_slice($this->filCourant(), 0, 1));
    }

    public function testPoserUnePageDepuisUneOffreRepreneLaGeneraleLaPlusRecenteSiElleExiste(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire('Question générale.');
        $generale = $this->idCourante();
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');

        $this->poserSujet('page:suivi');

        self::assertSame($generale, $this->idCourante());
        self::assertContains('Question générale.', $this->filCourant());
    }

    public function testPoserUnePageGardeLaConversationCouranteSiElleEstGenerale(): void
    {
        $this->ecrire('Question libre.');
        $generale = $this->idCourante();

        $this->poserSujet('page:profil');

        self::assertSame($generale, $this->idCourante());
        self::assertSame(1, $this->nombreDeConversations());
        self::assertContains('Question libre.', $this->filCourant());
    }

    public function testRetournerSurLOffreApresUnePageRepreneLOffre(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $offre = $this->idCourante();
        $this->poserSujet('page:profil');
        $this->ecrire('Question générale.');

        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertSame($offre, $this->idCourante());
        self::assertSame(2, $this->nombreDeConversations());
    }
}
