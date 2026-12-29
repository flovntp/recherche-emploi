<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\Candidature;
use App\Profil\StockProfil;
use App\Recherche\Recherche;
use App\Reglages\StockReglages;
use App\Securite\JetonFormulaire;
use App\Tests\Support\NavigateurTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Un formulaire dont le jeton est refusé ne change rien : retour à la même page (303) avec un message, sans la saisie.
 *
 * Le jeton « submit » est sans état : un jeton trop court (« faux ») est refusé quoi que disent Referer ou Origin,
 * et la requête n'est pas arrêtée avant par RefusAutreSite (ni Sec-Fetch-Site ni Origin).
 */
final class JetonRefuseTest extends NavigateurTestCase
{
    private const SAISIE = 'Zorgblub-saisie-pirate';
    private const JETON_FAUX = 'faux';

    public function testLeProfilRefuseNeSEnregistrePas(): void
    {
        $this->profilCamille();
        $avant = static::getContainer()->get(StockProfil::class)->charger()->getNomComplet();

        $this->soumettreRefuse('/profil', 'profil', ['nomComplet' => self::SAISIE]);

        self::assertSame($avant, static::getContainer()->get(StockProfil::class)->charger()->getNomComplet());
    }

    public function testLeDelaiDeRelanceRefuseNeSEnregistrePas(): void
    {
        $avant = $this->reglages()->getRelanceJours();

        $this->soumettreRefuse('/reglages', 'delai_relance', ['relanceJours' => '77']);

        self::assertSame($avant, $this->reglages()->getRelanceJours());
    }

    public function testLeChoixDeLIaRefuseNeSEnregistrePas(): void
    {
        $avant = $this->reglages()->getFournisseurActif();

        $this->soumettreRefuse('/reglages', 'reglages_ia', ['fournisseur' => '']);

        self::assertSame($avant, $this->reglages()->getFournisseurActif());
        self::assertNotNull($avant, 'le test part d\'une IA choisie');
    }

    public function testUneNouvelleRechercheRefuseeNEstPasCreee(): void
    {
        $this->soumettreRefuse('/recherches/nouvelle', 'recherche', ['titre' => self::SAISIE, 'intitules' => 'Développeur PHP', 'remote' => '1', 'active' => '1']);

        self::assertSame(0, $this->em()->getRepository(Recherche::class)->count([]));
    }

    public function testLaModificationDUneRechercheRefuseeNeChangeRien(): void
    {
        $id = $this->rechercheExistante();

        $this->soumettreRefuse('/recherches/'.$id.'/modifier', 'recherche', ['titre' => self::SAISIE, 'intitules' => 'Autre poste', 'remote' => '1']);

        self::assertSame('Veille PHP', $this->em()->find(Recherche::class, $id)->titre());
    }

    public function testLaPlanificationRefuseeNeChangeRien(): void
    {
        $this->soumettreRefuse('/recherches/planification', 'planification', ['executionsParJour' => '4', 'villeParDefaut' => self::SAISIE], '/recherches');

        self::assertNotSame(self::SAISIE, $this->reglages()->getVilleParDefaut());
    }

    public function testUneCandidatureAjouteeRefuseeNEstPasCreee(): void
    {
        $this->soumettreRefuse('/suivi/ajouter', 'candidature', ['entreprise' => self::SAISIE, 'intitule' => 'Développeur PHP', 'statut' => 'À envoyer']);

        self::assertSame(0, $this->em()->getRepository(Candidature::class)->count([]));
    }

    public function testLaModificationDUneCandidatureRefuseeNeChangeRien(): void
    {
        $id = (int) $this->candidature()->getId();

        $this->soumettreRefuse('/suivi/'.$id, 'candidature', ['entreprise' => self::SAISIE, 'intitule' => 'Développeur PHP', 'statut' => 'À envoyer']);

        self::assertSame('Acme', $this->em()->find(Candidature::class, $id)->getEntreprise());
    }

    public function testUneAutreErreurDeValidationGardeLaPage422AvecLaSaisie(): void
    {
        $page = $this->client->request('GET', '/suivi/ajouter');
        $formulaire = $page->filter('form')->reduce(static fn (Crawler $f): bool => $f->filter('input[name="candidature[_token]"]')->count() > 0)->form();

        $this->client->submit($formulaire, ['candidature[entreprise]' => '', 'candidature[intitule]' => 'Poste '.self::SAISIE]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Poste '.self::SAISIE, $this->contenu());
        self::assertStringNotContainsString(JetonFormulaire::MESSAGE, (new Crawler($this->contenu()))->text());
        self::assertSame(0, $this->em()->getRepository(Candidature::class)->count([]));
    }

    /**
     * Envoie le formulaire avec un jeton refusé : 303 vers la même page, message d'erreur, aucune trace de la saisie.
     *
     * @param array<string, string> $champs
     * @param ?string               $retour le chemin de la redirection, si la page du formulaire n'accepte que POST
     */
    private function soumettreRefuse(string $chemin, string $formulaire, array $champs, ?string $retour = null): void
    {
        $donnees = [$formulaire => $champs + ['_token' => self::JETON_FAUX]];
        $this->client->request('POST', $chemin, $donnees);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($retour ?? $chemin, $this->cheminRedirige());
        $page = $this->client->followRedirect();
        self::assertStringContainsString(JetonFormulaire::MESSAGE, $page->text());
        self::assertStringNotContainsString(self::SAISIE, $this->contenu());
    }

    private function reglages(): \App\Reglages\Reglages
    {
        return static::getContainer()->get(StockReglages::class)->charger();
    }

    private function rechercheExistante(): int
    {
        $recherche = new Recherche();
        $recherche->setTitre('Veille PHP');
        $recherche->setIntitules(['Développeur PHP']);
        $recherche->setRemote(true);
        $this->em()->persist($recherche);
        $this->em()->flush();

        return (int) $recherche->getId();
    }
}
