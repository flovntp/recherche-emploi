<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Configuration\CoffreSecrets;
use App\Mcp\Proposition\ElementProposition;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Mcp\Proposition\TypeProposition;
use App\Profil\Profil;
use App\Profil\ProfilHydrateur;
use App\Recherche\Recherche;
use App\Tests\Mcp\BaseEcranMcpTestCase;
use App\Tests\Profil\ProfilTest;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/** Écran « À confirmer » : propositions venues de /mcp, confirmation, annulation, refus. Données fictives. */
final class PropositionControllerTest extends BaseEcranMcpTestCase
{
    private function brancher(): void
    {
        $this->demarrer();
        $this->coffre()->enregistrer(CoffreSecrets::MCP_TOKEN, self::JETON);
    }

    private function ecran(): Crawler
    {
        $page = $this->client->request('GET', '/propositions');
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function proposerRecherche(string $intitule = 'Développeur PHP'): int
    {
        return (int) $this->appelerOutil('proposer_recherche', ['intitules' => [$intitule]])['proposition_id'];
    }

    /** Envoie le formulaire puis suit le retour vers l'écran. */
    private function envoyer(Form $formulaire): Crawler
    {
        $this->client->submit($formulaire);
        self::assertResponseRedirects('/propositions');

        return $this->client->followRedirect();
    }

    private function etat(int $id): EtatProposition
    {
        $this->em()->clear();

        return $this->em()->find(PropositionEcriture::class, $id)->getEtat();
    }

    private function nombreRecherches(): int
    {
        return $this->em()->getRepository(Recherche::class)->count([]);
    }

    private function deposerDirectement(string $origine, string $titre, ?string $apres = 'x'): int
    {
        $element = new ElementProposition('echange.ajouter', $titre, ['id' => 1, 'texte' => 'x'], [['champ' => 'Texte', 'avant' => null, 'apres' => $apres]]);
        $proposition = new PropositionEcriture(TypeProposition::Echange, [$element], $origine, new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em()->persist($proposition);
        $this->em()->flush();

        return (int) $proposition->getId();
    }

    public function testDeBoutEnBoutUnAppelMcpEstConfirmeDansLEcranPuisEcrit(): void
    {
        $this->brancher();
        $reponse = $this->appelerOutil('proposer_recherche', ['intitules' => ['Développeur PHP']]);

        self::assertSame('http://localhost/propositions', $reponse['adresse_confirmation']);
        self::assertStringContainsString('http://localhost/propositions', $reponse['message']);
        self::assertSame(0, $this->nombreRecherches());

        $page = $this->ecran();
        self::assertCount(1, $page->filter('article.ecriture'));
        self::assertStringContainsString('Proposé le', $this->contenu());
        $page = $this->envoyer($page->selectButton('Confirmer')->form());

        self::assertSame(1, $this->nombreRecherches());
        self::assertStringContainsString('Noté :', $page->filter('.bandeau.ok')->text());
        self::assertStringContainsString('Recherche créée', $page->filter('.bandeau.ok')->text());
        self::assertCount(0, $page->filter('article.ecriture'));
    }

    public function testConfirmationPartielleNeNoteQueLesCasesCochees(): void
    {
        $this->brancher();
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());
        $this->em()->persist($profil);
        $this->em()->flush();
        $this->appelerOutil('proposer_modification_profil', ['titre' => 'Architecte IA', 'accroche' => 'Accroche refusée.']);

        $formulaire = $this->ecran()->selectButton('Confirmer les écritures cochées')->form();
        $formulaire['ecritures'][1]->untick();
        $this->envoyer($formulaire);

        $this->em()->clear();
        $relu = $this->em()->find(Profil::class, Profil::ID_UNIQUE);
        self::assertSame('Architecte IA', $relu->getTitre());
        self::assertSame('Développeuse back-end.', $relu->getResume());
    }

    public function testAucuneCaseCocheeEstRefuseSansFermerLaProposition(): void
    {
        $this->brancher();
        $id = (int) $this->appelerOutil('proposer_modification_profil', ['titre' => 'Architecte IA', 'accroche' => 'Accroche.'])['proposition_id'];

        $formulaire = $this->ecran()->selectButton('Confirmer les écritures cochées')->form();
        $formulaire['ecritures'][0]->untick();
        $formulaire['ecritures'][1]->untick();
        $page = $this->envoyer($formulaire);

        self::assertStringContainsString('Aucun élément coché', $page->filter('.bandeau.alerte')->text());
        self::assertSame(EtatProposition::EnAttente, $this->etat($id));
    }

    public function testLErreurDUnElementEstDite(): void
    {
        $this->brancher();
        $this->deposerDirectement('mcp-http', 'Échange fictif');

        $page = $this->envoyer($this->ecran()->selectButton('Confirmer')->form());

        self::assertStringContainsString('Non noté, Échange fictif', $page->filter('.bandeau.alerte')->text());
    }

    public function testAnnulationNEcritRien(): void
    {
        $this->brancher();
        $id = $this->proposerRecherche();

        $page = $this->envoyer($this->ecran()->selectButton('Annuler')->form());

        self::assertSame(EtatProposition::Annulee, $this->etat($id));
        self::assertSame(0, $this->nombreRecherches());
        self::assertStringContainsString('rien n\'a été modifié', $page->filter('.bandeau.info')->text());
    }

    public function testDoubleClicNEcritQuUneFois(): void
    {
        $this->brancher();
        $this->proposerRecherche();
        $formulaire = $this->ecran()->selectButton('Confirmer')->form();

        $this->envoyer($formulaire);
        $page = $this->envoyer($formulaire);

        self::assertSame(1, $this->nombreRecherches());
        self::assertStringContainsString('déjà été traitée', $page->filter('.bandeau.alerte')->text());
    }

    public function testUnePropositionDeLaDiscussionOuInconnueEstRefusee(): void
    {
        $this->brancher();
        $this->proposerRecherche();
        $discussion = $this->deposerDirectement('mcp-stdio', 'Échange de la discussion');
        $jeton = $this->ecran()->filter('article input[name="_token"]')->attr('value');
        self::assertStringNotContainsString('Échange de la discussion', $this->contenu());

        foreach ([$discussion, 9999] as $id) {
            foreach (['confirmer', 'annuler'] as $action) {
                $this->client->request('POST', '/propositions/'.$id.'/'.$action, ['_token' => $jeton]);
                self::assertResponseRedirects('/propositions');
                self::assertStringContainsString('ne se confirme pas sur cet écran', $this->client->followRedirect()->filter('.bandeau.alerte')->text());
            }
        }

        self::assertSame(EtatProposition::EnAttente, $this->etat($discussion));
    }

    public function testSansJetonCsrfValideRienNeChange(): void
    {
        $this->brancher();
        $id = $this->proposerRecherche();

        foreach (['confirmer', 'annuler'] as $action) {
            $this->client->request('POST', '/propositions/'.$id.'/'.$action, ['_token' => 'faux']);
            self::assertResponseRedirects('/propositions');
        }

        self::assertSame(EtatProposition::EnAttente, $this->etat($id));
        self::assertSame(0, $this->nombreRecherches());
    }

    public function testLeTexteDeLIAEstEchappe(): void
    {
        $this->brancher();
        $this->deposerDirectement('mcp-http', '<script>alert("titre")</script>', '<img src=x onerror=alert(1)>');

        $this->ecran();

        self::assertStringContainsString('&lt;script&gt;alert(&quot;titre&quot;)&lt;/script&gt;', $this->contenu());
        self::assertStringContainsString('&lt;img src=x', $this->contenu());
        self::assertStringNotContainsString('<script>alert', $this->contenu());
        self::assertStringNotContainsString('<img src=x', $this->contenu());
    }

    public function testLeMenuCompteLesPropositionsExterieuresEnAttente(): void
    {
        $this->brancher();
        self::assertCount(0, $this->ecran()->filter('.nav-compte'));
        $this->proposerRecherche();
        $this->proposerRecherche('Architecte IA');
        $this->deposerDirectement('mcp-stdio', 'Échange de la discussion');

        $page = $this->client->request('GET', '/profil');

        self::assertSame('2 en attente', $page->filter('.nav a[href="/propositions"] .nav-compte')->text());
        self::assertStringContainsString('2 propositions à confirmer', (string) $page->filter('#plus')->attr('aria-label'));
    }

    public function testLEtatVideExpliqueLEcranEtMeneAuBranchement(): void
    {
        $this->demarrer();

        $page = $this->ecran();

        self::assertStringContainsString('Rien à confirmer', $page->filter('.vide')->text());
        self::assertCount(1, $page->filter('.vide a[href="/assistant/etape/6"]'));

        $this->coffre()->enregistrer(CoffreSecrets::MCP_TOKEN, self::JETON);
        self::assertCount(0, $this->ecran()->filter('.vide a'));
    }
}
