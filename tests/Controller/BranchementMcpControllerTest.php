<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Configuration\CoffreSecrets;
use App\Tests\Mcp\BaseEcranMcpTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Session\Session;

/** Étape 6 du guidage : jeton créé, montré une seule fois, remplacé, effacé. Jetons fictifs. */
final class BranchementMcpControllerTest extends BaseEcranMcpTestCase
{
    private const ETAPE = '/assistant/etape/6';

    private function etape(): Crawler
    {
        $page = $this->client->request('GET', self::ETAPE);
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * Envoie le formulaire de l'étape qui vise cette adresse, puis suit le retour. (Le déclencheur d'une confirmation
     * porte le même mot que son bouton d'envoi : on vise le formulaire, pas le bouton.)
     */
    private function envoyer(string $action): Crawler
    {
        $this->client->submit($this->etape()->filter('form[action="'.$action.'"]')->form());
        self::assertResponseRedirects(self::ETAPE);

        return $this->client->followRedirect();
    }

    private function jeton(): ?string
    {
        return $this->coffre()->lire(CoffreSecrets::MCP_TOKEN);
    }

    private function cacheControl(): string
    {
        return (string) $this->client->getResponse()->headers->get('Cache-Control');
    }

    public function testCreerMontreLeJetonUneSeuleFoisSansCacheNiSession(): void
    {
        $this->demarrer();

        $page = $this->envoyer('/branchement-mcp/jeton');

        $jeton = (string) $this->jeton();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $jeton);
        self::assertSame($jeton, $page->filter('[data-controller="secret-masque"]')->attr('data-secret-masque-valeur-value'));
        self::assertStringContainsString('no-store', $this->cacheControl());
        self::assertCount(1, $page->filter('head meta[name="turbo-cache-control"][content="no-cache"]'));
        self::assertStringNotContainsString($jeton, $page->filter('body')->text(), 'jamais en clair dans le texte visible');
        $copies = $page->filter('[data-copier-contenu-value]')->extract(['data-copier-contenu-value']);
        self::assertCount(2, $copies);
        self::assertStringContainsString('claude mcp add --transport http vntp-emploi http://localhost/mcp --header "Authorization: Bearer '.$jeton.'"', $copies[0]);
        self::assertSame($jeton, json_decode($copies[1], true, 512, \JSON_THROW_ON_ERROR)['mcpServers']['vntp-emploi']['env']['VNTP_MCP_TOKEN']);
        $session = $this->client->getRequest()->getSession();
        self::assertInstanceOf(Session::class, $session);
        self::assertStringNotContainsString($jeton, serialize($session->all()));

        $this->etape();
        self::assertStringNotContainsString($jeton, $this->contenu());
        self::assertStringContainsString('Jeton configuré', $this->contenu());
        self::assertStringNotContainsString('no-store', $this->cacheControl());
    }

    public function testDerriereUnRelaisHttpsLAdresseACopierEstEnHttps(): void
    {
        $this->demarrer();
        $this->client->setServerParameter('HTTP_X_FORWARDED_PROTO', 'https');

        $copies = $this->envoyer('/branchement-mcp/jeton')->filter('[data-copier-contenu-value]')->extract(['data-copier-contenu-value']);

        self::assertCount(2, $copies);
        self::assertStringContainsString(' https://localhost/mcp ', $copies[0]);
        self::assertStringNotContainsString('--allow-http', $copies[1]);
    }

    public function testRemplacerChangeLeJetonEtCreerNeLeRemplaceJamais(): void
    {
        $this->demarrer();
        $creation = $this->etape()->selectButton('Créer le jeton')->form();
        $this->client->submit($creation);
        $premier = $this->jeton();

        $this->client->submit($creation);
        self::assertSame($premier, $this->jeton(), 'un second envoi de « Créer » ne change rien');

        $this->envoyer('/branchement-mcp/jeton/remplacer');
        self::assertNotSame($premier, $this->jeton());
        self::assertStringContainsString((string) $this->jeton(), $this->contenu());
    }

    public function testDebrancherEffaceLeJeton(): void
    {
        $this->demarrer();
        $this->coffre()->enregistrer(CoffreSecrets::MCP_TOKEN, self::JETON);
        self::assertStringContainsString('cesseront de fonctionner', $this->etape()->filter('.confirmation')->text());

        $page = $this->envoyer('/branchement-mcp/debrancher');

        self::assertNull($this->jeton());
        self::assertCount(1, $page->selectButton('Créer le jeton'));
    }

    public function testSansJetonCsrfValideRienNeChange(): void
    {
        $this->demarrer();
        $this->coffre()->enregistrer(CoffreSecrets::MCP_TOKEN, self::JETON);

        foreach (['/branchement-mcp/jeton', '/branchement-mcp/jeton/remplacer', '/branchement-mcp/debrancher'] as $adresse) {
            $this->client->request('POST', $adresse, ['_token' => 'faux']);
            self::assertResponseRedirects(self::ETAPE);
        }

        self::assertSame(self::JETON, $this->jeton());
    }

    public function testUnJetonDEnvironnementEstPrioritaireEtNeSeRemplacePas(): void
    {
        $this->demarrer(self::JETON);

        $page = $this->etape();

        self::assertStringContainsString('prioritaire', $page->filter('main')->text());
        self::assertCount(0, $page->selectButton('Créer le jeton'));
        self::assertCount(0, $page->selectButton('Remplacer'));
        self::assertCount(0, $page->selectButton('Débrancher'));
        self::assertStringNotContainsString(self::JETON, $this->contenu());
    }

    public function testUnHoteNonAccepteEstSignaleAvecCeQuIlFautRegler(): void
    {
        $this->demarrer();

        self::assertCount(0, $this->etape()->filter('main .bandeau.alerte'));

        $page = $this->client->request('GET', self::ETAPE, server: ['HTTP_HOST' => 'serveur.example']);

        self::assertStringContainsString('serveur.example', $page->filter('main .bandeau.alerte')->text());
        self::assertStringContainsString('MCP_HOTES_AUTORISES', $page->filter('main .bandeau.alerte')->text());
    }
}
