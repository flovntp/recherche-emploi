<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\Discussion;
use PHPUnit\Framework\Attributes\DataProvider;

/** Le champ « conversation » des actions, et les routes ouvrir et supprimer : cible, refus 422 sans écriture ni appel de l'IA, jeton, méthode. */
final class ConversationChampHttpTest extends BaseContexteOffreTestCase
{
    private const JETON_REFUSE = 'Jeton de sécurité invalide : rechargez la page puis réessayez.';

    private int $ancienne = 0;
    private int $courante = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ancienne = $this->conversationAvecEchange('Profil de Camille', 1, 'page:profil', 'session-ancienne');
        $this->courante = $this->conversationAvecEchange('Relances Acme Exemple', 2, null, 'session-courante');
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        foreach (['/message', '/reessayer', '/cv', '/contexte/retirer', '/nouvelle', '/proposition/1/confirmer', '/proposition/1/annuler'] as $suite) {
            yield $suite => [$suite];
        }
    }

    /** @return iterable<string, array{string|array<int, string>}> */
    public static function valeursRefusees(): iterable
    {
        yield 'identifiant inconnu' => ['99999'];
        yield 'tableau' => [['1']];
        yield 'trop grand' => ['99999999999999999999999'];
        yield 'texte' => ['abc'];
        yield 'zéro' => ['0'];
        yield 'négatif' => ['-3'];
        yield 'décimal' => ['1.5'];
    }

    /** La réponse, entités HTML décodées (le panneau écrit « n&#039;existe »). */
    private function texteRecu(): string
    {
        return html_entity_decode($this->contenu(), \ENT_QUOTES);
    }

    /** @param string|array<int, string> $valeur */
    private function verifierRefus(string $suite, string|array $valeur): void
    {
        $messages = $this->nombreDeMessagesTotal();
        $this->envoyerADiscussion($suite, ['conversation' => $valeur, 'message' => 'Ne doit pas être écrit']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(Discussion::CONVERSATION_INCONNUE, $this->texteRecu());
        self::assertSame($messages, $this->nombreDeMessagesTotal(), 'rien n\'est écrit');
        self::assertSame([], $this->claude()->messages, 'l\'IA n\'est pas appelée');
        self::assertSame($this->courante, $this->idCourante(), 'la courante ne change pas');
    }

    public function testLeChampConversationEcritDansLaConversationViseeQuiDevientLaCourante(): void
    {
        $this->envoyerADiscussion('/message', ['message' => 'Question pour le profil', 'conversation' => (string) $this->ancienne]);

        self::assertResponseRedirects('/discussion', 303);
        self::assertSame($this->ancienne, $this->idCourante());
        self::assertSame('Question pour le profil', $this->textesDe($this->ancienne)[2]);
        self::assertSame(['Question de Camille', 'Réponse pour Camille'], $this->textesDe($this->courante));
        self::assertSame('session-ancienne', $this->claude()->sessions[0], 'la session de Claude est celle de la conversation visée');
    }

    public function testSansChampLActionVisaitLaCourante(): void
    {
        $this->envoyerADiscussion('/message', ['message' => 'Question libre']);

        self::assertSame($this->courante, $this->idCourante());
        self::assertSame('Question libre', $this->textesDe($this->courante)[2]);
        self::assertSame('session-courante', $this->claude()->sessions[0]);
    }

    public function testNouvelleAvecLeChampRangeLaConversationViseeEtOuvreUneVideSurSonSujet(): void
    {
        $this->envoyerADiscussion('/nouvelle', ['conversation' => (string) $this->ancienne]);

        self::assertResponseRedirects('/discussion', 303);
        self::assertNotContains($this->idCourante(), [$this->ancienne, $this->courante]);
        self::assertSame('page:profil', $this->sujetEnBase());
        self::assertSame(2, count($this->textesDe($this->ancienne)), 'l\'ancienne est gardée');
    }

    public function testRetirerAvecLeChampRetireLeSujetDeLaConversationVisee(): void
    {
        $this->envoyerADiscussion('/contexte/retirer', ['conversation' => (string) $this->ancienne]);

        self::assertResponseRedirects('/discussion', 303);
        self::assertSame($this->ancienne, $this->idCourante());
        self::assertNull($this->sujetEnBase());
        self::assertCount(2, $this->textesDe($this->ancienne), 'le fil est gardé');
    }

    public function testOuvrirRendLaConversationCouranteEtRedirigeVersLePanneau(): void
    {
        $this->ouvrirConversation($this->ancienne);

        self::assertResponseRedirects('/discussion', 303);
        self::assertSame($this->ancienne, $this->idCourante());
        self::assertSame([], $this->claude()->messages);
    }

    public function testSupprimerRetireLaConversationEtRedirigeVersLHistorique(): void
    {
        $this->supprimerConversation($this->ancienne);

        self::assertResponseRedirects('/discussion/conversations', 303);
        self::assertSame([], $this->textesDe($this->ancienne));
        self::assertSame($this->courante, $this->idCourante());
    }

    public function testSupprimerLaCouranteOuvreUneGeneraleVide(): void
    {
        $this->supprimerConversation($this->courante);

        self::assertResponseRedirects('/discussion/conversations', 303);
        self::assertNotSame($this->courante, $this->idCourante());
        self::assertNull($this->sujetEnBase());
        self::assertSame([], $this->historique()->messages());
    }

    public function testSupprimerLaCouranteDUneOffreEnOuvreUneVideSurLaMemeOffre(): void
    {
        $sujet = 'offre:'.$this->offre->getId();
        $this->poserSujet($sujet);
        $this->ecrire();
        $supprimee = $this->idCourante();

        $this->supprimerConversation($supprimee);

        self::assertNotSame($supprimee, $this->idCourante());
        self::assertSame($sujet, $this->sujetEnBase());
        self::assertSame([], $this->historique()->messages());
    }

    #[DataProvider('actions')]
    public function testUneConversationInconnueEstRefuseeParChaqueAction(string $suite): void
    {
        $this->verifierRefus($suite, '99999');
    }

    /** @param string|array<int, string> $valeur */
    #[DataProvider('valeursRefusees')]
    public function testUnChampMalFormeOuInconnuEstRefuse(string|array $valeur): void
    {
        $this->verifierRefus('/message', $valeur);
    }

    public function testOuvrirOuSupprimerUneConversationInconnueEstRefuse(): void
    {
        $this->ouvrirConversation(99999);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(Discussion::CONVERSATION_INCONNUE, $this->texteRecu());
        $this->supprimerConversation(99999);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(Discussion::CONVERSATION_INCONNUE, $this->texteRecu());
        self::assertSame($this->courante, $this->idCourante());
        self::assertSame(4, $this->nombreDeMessagesTotal());
    }

    public function testOuvrirEtSupprimerAvecUnJetonFauxNeChangentRien(): void
    {
        $this->ouvrirConversation($this->ancienne, 'jeton-faux');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::JETON_REFUSE, $this->texteRecu());
        $this->supprimerConversation($this->ancienne, 'jeton-faux');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::JETON_REFUSE, $this->texteRecu());

        self::assertSame($this->courante, $this->idCourante());
        self::assertCount(2, $this->textesDe($this->ancienne));
        self::assertSame(2, $this->nombreDeConversations());
    }

    #[DataProvider('adressesEnPost')]
    public function testUnGetSurOuvrirOuSupprimerEstRefuse(string $adresse): void
    {
        $this->client->request('GET', $adresse);

        self::assertResponseStatusCodeSame(405);
        self::assertSame(2, $this->nombreDeConversations());
        self::assertSame(4, $this->nombreDeMessagesTotal());
    }

    /** @return iterable<string, array{string}> */
    public static function adressesEnPost(): iterable
    {
        yield 'ouvrir' => ['/discussion/conversations/1/ouvrir'];
        yield 'supprimer' => ['/discussion/conversations/1/supprimer'];
    }

    public function testLaPoseDeContexteIgnoreLeChampConversation(): void
    {
        $this->envoyerADiscussion('/contexte', ['sujet' => 'page:suivi', 'conversation' => '99999']);

        self::assertResponseRedirects('/discussion', 303);
        self::assertSame('page:suivi', $this->sujetEnBase());
    }

    public function testLePanneauRefuseAfficheLaConversationCourante(): void
    {
        $this->envoyerADiscussion('/message', ['message' => 'x', 'conversation' => '99999']);

        $panneau = $this->client->getCrawler()->filter('form#disc-formulaire[data-conversation]');
        self::assertCount(1, $panneau);
        self::assertSame((string) $this->courante, $panneau->attr('data-conversation'));
    }
}
