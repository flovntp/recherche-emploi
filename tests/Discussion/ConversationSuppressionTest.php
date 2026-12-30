<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Candidature\Candidature;
use App\Candidature\StatutCandidature;
use App\Mcp\Outil\OutilsSuiviEcriture;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;

/** R9 : supprimer une conversation retire ses messages, annule ses propositions en attente et laisse ce qui est déjà noté. */
final class ConversationSuppressionTest extends BaseDiscussionTestCase
{
    private int $entreprise = 0;

    /** Un tour où « Claude » dépose une proposition de candidature (une entreprise différente à chaque tour). */
    private function jouerAvecProposition(string $message): void
    {
        $this->monter(fn () => $this->service(OutilsSuiviEcriture::class)->proposerCandidature(
            entreprise: 'Acme Exemple '.(++$this->entreprise),
            poste: 'Architecte IA',
            statut: StatutCandidature::Envoyee,
            date_envoi: '2026-12-20',
        ), 'Je propose, confirmez dans la carte.');
        $this->discussion->envoyer($message);
    }

    private function etat(int $proposition): EtatProposition
    {
        $this->em->clear();

        return $this->em->find(PropositionEcriture::class, $proposition)->getEtat();
    }

    /** Une conversation avec un échange, puis une autre devient courante : rend l'identifiant de la première. */
    private function conversationPuisUneAutre(): int
    {
        $this->monter();
        $this->discussion->envoyer('Premier message');
        $premiere = $this->idCourante();
        $this->discussion->nouvelle();
        $this->discussion->envoyer('Message de l\'autre conversation');

        return $premiere;
    }

    public function testLesMessagesDeLaConversationSupprimeePartentCeuxDesAutresRestent(): void
    {
        $premiere = $this->conversationPuisUneAutre();
        $autre = $this->idCourante();

        self::assertTrue($this->conversations->supprimer($premiere));

        self::assertSame([], $this->textesDe($premiere));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM discussion_session WHERE id = ?', [$premiere]));
        self::assertSame('Message de l\'autre conversation', $this->textesDe($autre)[0]);
    }

    public function testSupprimerUneAutreConversationLaisseLaCouranteEnPlace(): void
    {
        $premiere = $this->conversationPuisUneAutre();
        $courante = $this->idCourante();

        $this->conversations->supprimer($premiere);

        self::assertSame($courante, $this->idCourante());
        self::assertSame(1, $this->nombreDeConversations());
    }

    public function testSupprimerLaCouranteOuvreUneGeneraleVide(): void
    {
        $this->conversationPuisUneAutre();
        $courante = $this->idCourante();
        $this->historique->poserSujet('page:profil');

        self::assertTrue($this->conversations->supprimer($courante));

        self::assertNotSame($courante, $this->idCourante());
        self::assertNull($this->ligneCourante()['sujet']);
        self::assertSame([], $this->historique->messages());
    }

    public function testSupprimerUneConversationInconnueNeChangeRien(): void
    {
        $this->conversationPuisUneAutre();
        $avant = $this->nombreDeMessagesTotal();

        self::assertFalse($this->conversations->supprimer(99999));

        self::assertSame($avant, $this->nombreDeMessagesTotal());
    }

    public function testLesPropositionsEnAttenteDeLaConversationSontAnnuleesEtCellesDesAutresRestent(): void
    {
        $this->jouerAvecProposition('Ajoute Acme.');
        $enAttente = $this->numeroProposition();
        $supprimee = $this->idCourante();
        $this->discussion->nouvelle();
        $this->jouerAvecProposition('Ajoute Globex.');
        $autre = $this->numeroProposition();

        $this->conversations->supprimer($supprimee);

        self::assertSame(EtatProposition::Annulee, $this->etat($enAttente));
        self::assertSame(EtatProposition::EnAttente, $this->etat($autre));
    }

    public function testCeQuiEstDejaNoteResteNote(): void
    {
        $this->jouerAvecProposition('Ajoute Acme.');
        $appliquee = $this->numeroProposition();
        $this->decision->confirmer($appliquee, []);
        $conversation = $this->idCourante();
        $this->jouerAvecProposition('Ajoute Globex.');

        $this->conversations->supprimer($conversation);

        self::assertSame(EtatProposition::Appliquee, $this->etat($appliquee));
        $this->em->clear();
        self::assertSame(1, $this->em->getRepository(Candidature::class)->count([]), 'la candidature notée est toujours là');
    }
}
