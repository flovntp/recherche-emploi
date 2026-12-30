<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Configuration\CoffreSecrets;
use App\Discussion\Conversations;
use App\Discussion\HistoriqueDiscussion;
use App\Discussion\MessageDiscussion;
use App\Discussion\RoleMessage;
use App\Ia\RegistreFournisseurs;
use App\Mcp\Proposition\ElementProposition;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\TypeProposition;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

/** Le panneau vu du navigateur : texte de l'IA échappé, jeton CSRF exigé, bouton « Discuter » dans la barre, fournisseur sans outils signalé. */
final class DiscussionHttpTest extends WebTestCase
{
    private const JETON_REFUSE = 'Jeton de sécurité invalide : rechargez la page puis réessayez.';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private HistoriqueDiscussion $historique;

    /** @param list<array<mixed>> $reponses */
    private function demarrer(array $reponses = []): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $conteneur = static::getContainer();
        $this->em = $conteneur->get('doctrine')->getManager();
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $conteneur->set(RegistreFournisseurs::class, Montage::registre(new FournisseurFactice($reponses, 'codex')));
        $this->historique = new HistoriqueDiscussion($this->em, new MockClock('2026-12-26 10:00:00'), $conteneur->get(CoffreSecrets::class), new Conversations($this->em));
    }

    private function jeton(): string
    {
        return (string) $this->client->request('GET', '/discussion')->filter('input[name="_token"]')->first()->attr('value');
    }

    private function proposition(): PropositionEcriture
    {
        $element = new ElementProposition('echange.ajouter', '<script>alert("titre")</script>', ['id' => 1, 'texte' => 'x'], [
            ['champ' => 'Texte', 'avant' => null, 'apres' => '<b>gras</b> <img src=x onerror=alert(1)>'],
        ]);
        $proposition = new PropositionEcriture(TypeProposition::Echange, [$element], 'mcp-stdio', new \DateTimeImmutable('2026-12-26 09:00:00'));
        $this->em->persist($proposition);
        $this->em->flush();

        return $proposition;
    }

    public function testLeTexteDeLIAEtLesCartesSontRendusEchappes(): void
    {
        $this->demarrer();
        $this->historique->ajouter(RoleMessage::Assistant, '<script>alert(1)</script> Bonjour Camille');
        $this->historique->ajouter(RoleMessage::Proposition, '', (int) $this->proposition()->getId());

        $page = $this->client->request('GET', '/discussion');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Bonjour Camille', $html);
        self::assertStringContainsString('&lt;script&gt;alert(&quot;titre&quot;)&lt;/script&gt;', $html);
        self::assertStringContainsString('&lt;b&gt;gras&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertCount(1, $page->filter('[role="log"]'));
        self::assertSame('Confirmer', trim($page->filter('article button[type="submit"]')->first()->text()));
    }

    public function testLeBoutonDiscuterEstDansLaBarreDeChaqueEcran(): void
    {
        $this->demarrer();

        $page = $this->client->request('GET', '/profil');

        self::assertCount(1, $page->filter('header.barre button[data-discussion-ouvrir]'));
        self::assertCount(1, $page->filter('aside#panneau-discussion[hidden][data-turbo-permanent]'));
    }

    public function testUneActionSansJetonValideNeFaitRien(): void
    {
        $this->demarrer([['reponse' => 'Ne doit jamais être appelé.']]);
        $id = (int) $this->proposition()->getId();
        $this->historique->ajouter(RoleMessage::Proposition, '', $id);

        $this->client->request('POST', '/discussion/message', ['message' => 'Bonjour', '_token' => 'faux']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::JETON_REFUSE, (string) $this->client->getResponse()->getContent());
        $this->client->request('POST', '/discussion/proposition/'.$id.'/confirmer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::JETON_REFUSE, (string) $this->client->getResponse()->getContent());
        $this->client->request('POST', '/discussion/message', ['message' => 'Bonjour encore', '_token' => 'faux']);

        $this->em->clear();
        self::assertSame(EtatProposition::EnAttente, $this->em->find(PropositionEcriture::class, $id)->getEtat());
        $roles = array_map(static fn ($m): string => $m->getRole()->value, $this->historique->messages());
        self::assertNotContains('utilisateur', $roles);
        self::assertCount(1, $roles, 'seule la proposition de départ est en base : le refus n\'ajoute aucun message');
        self::assertSame(1, $this->em->getRepository(MessageDiscussion::class)->count([]));
    }

    public function testUnFournisseurSansOutilsRepondEtLInterfaceLeDit(): void
    {
        $this->demarrer([['reponse' => 'Bonjour Camille, comment puis-je aider ?']]);
        $jeton = $this->jeton();

        $this->client->request('POST', '/discussion/message', ['message' => 'Bonjour', '_token' => $jeton]);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();

        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Bonjour Camille, comment puis-je aider ?', $contenu);
        self::assertStringContainsString('mais pas noter dans l\'appli', $contenu);
        self::assertStringContainsString('Discussion avec Fournisseur factice', $contenu);
    }
}
