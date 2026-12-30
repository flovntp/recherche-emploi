<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Candidature\StatutCandidature;
use App\Offre\Offre;
use App\Tests\Support\NavigateurTestCase;
use App\Tests\Support\SuiviFactice;
use Symfony\Component\DomCrawler\Crawler;

/** Ce que le suivi sait d'une offre, dans sa carte : envoyée, ou semblable à une candidature, avec un lien vers /suivi/{id}. */
final class SuiviDansLaListeTest extends NavigateurTestCase
{
    private const DATE_ENVOI = '29/12/2026';

    private Offre $offre;
    private int $offreId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profilCamille();
        $this->offre = $this->offre('Développeur PHP', 'Acme', '1');
        $this->offreId = (int) $this->offre->getId();
    }

    /** Une autre offre d'une autre source, de même entreprise et d'intitulé proche. */
    private function offreSemblable(): int
    {
        return (int) $this->offre('PHP Developer H/F', 'Acme', '2', 'https://exemple.test/annonce/2')->getId();
    }

    private function suivre(StatutCandidature $statut, ?string $envoyeeLe = SuiviFactice::ENVOI, bool $liee = true, string $intitule = 'Développeur PHP'): int
    {
        $offre = $liee ? $this->em()->find(Offre::class, $this->offreId) : null;

        return (int) SuiviFactice::candidature($this->em(), 'Acme', $intitule, $statut, $offre, $envoyeeLe)->getId();
    }

    private function carte(string $adresse, int $offreId): Crawler
    {
        $page = $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        return $page->filter('#offre-'.$offreId);
    }

    private function repere(Crawler $carte): Crawler
    {
        return $carte->filter('p[data-suivi]');
    }

    private function verifierRepere(Crawler $carte, string $type, string $texte, int $candidatureId): void
    {
        $repere = $this->repere($carte);
        self::assertCount(1, $repere, 'au plus un repère par carte');
        self::assertSame($type, $repere->attr('data-suivi'));
        self::assertSame($texte, trim(preg_replace('/\s+/', ' ', $repere->text()) ?? ''));
        self::assertSame('/suivi/'.$candidatureId, $repere->filter('a')->attr('href'));
    }

    private function boutonPostuler(Crawler $carte): int
    {
        return $carte->filterXPath('.//*[self::a or self::button][normalize-space(.)="Postuler"]')->count();
    }

    public function testUneOffreEnvoyeeIndiqueLaDateDEnvoi(): void
    {
        $id = $this->suivre(StatutCandidature::Envoyee);

        $this->verifierRepere($this->carte('/offres', $this->offreId), 'envoyee', 'Envoyée le '.self::DATE_ENVOI, $id);
    }

    public function testUneOffreAvecUnAutreStatutLeDitAvecLaDateDEnvoi(): void
    {
        $id = $this->suivre(StatutCandidature::Refusee);

        $this->verifierRepere($this->carte('/offres', $this->offreId), 'envoyee', 'Refusée · envoyée le '.self::DATE_ENVOI, $id);
    }

    public function testSansDateDEnvoiLeStatutSeulEstAffiche(): void
    {
        $id = $this->suivre(StatutCandidature::Refusee, null);

        $this->verifierRepere($this->carte('/offres', $this->offreId), 'envoyee', 'Refusée', $id);
    }

    public function testUneOffreSemblableAUneCandidatureEnvoyeeIndiqueSaDate(): void
    {
        $semblable = $this->offreSemblable();
        $id = $this->suivre(StatutCandidature::Envoyee, liee: false);

        $this->verifierRepere($this->carte('/offres', $semblable), 'semblable', 'Ressemble à votre candidature du '.self::DATE_ENVOI, $id);
    }

    public function testUneOffreSemblableAUneCandidatureEnvoyeeSansDateLeDitSansDate(): void
    {
        $semblable = $this->offreSemblable();
        $id = $this->suivre(StatutCandidature::Envoyee, null, liee: false);

        $this->verifierRepere($this->carte('/offres', $semblable), 'semblable', 'Ressemble à une candidature de votre suivi', $id);
    }

    public function testUneOffreSemblableAUneCandidatureAEnvoyerParleDUneOffre(): void
    {
        $semblable = $this->offreSemblable();
        $id = $this->suivre(StatutCandidature::AEnvoyer, null, liee: false);

        $this->verifierRepere($this->carte('/offres', $semblable), 'semblable', 'Ressemble à une offre de votre suivi', $id);
    }

    public function testUneOffreEnvoyeeSemblableAUneAutreNAffichePasLeRepereSemblable(): void
    {
        $id = $this->suivre(StatutCandidature::Envoyee);
        $this->suivre(StatutCandidature::Envoyee, liee: false, intitule: 'PHP Developer');

        $this->verifierRepere($this->carte('/offres', $this->offreId), 'envoyee', 'Envoyée le '.self::DATE_ENVOI, $id);
    }

    public function testUneOffreSurLaQuelleLaCandidatureResteAEnvoyerGardeLeRepereSemblable(): void
    {
        $this->suivre(StatutCandidature::AEnvoyer, null);
        $envoyee = $this->suivre(StatutCandidature::Envoyee, liee: false, intitule: 'PHP Developer');

        $this->verifierRepere($this->carte('/offres', $this->offreId), 'semblable', 'Ressemble à votre candidature du '.self::DATE_ENVOI, $envoyee);
    }

    public function testUneOffreAEnvoyerSansSemblableNAPasDeRepere(): void
    {
        $this->suivre(StatutCandidature::AEnvoyer, null);

        self::assertCount(0, $this->repere($this->carte('/offres', $this->offreId)));
    }

    public function testUneOffreSansRapportAvecLeSuiviNAPasDeRepereEtGardePostuler(): void
    {
        $autre = (int) $this->offre('Architecte réseau', 'Hooli', '3', 'https://exemple.test/annonce/3')->getId();
        $this->suivre(StatutCandidature::Envoyee);

        $carte = $this->carte('/offres', $autre);

        self::assertCount(0, $this->repere($carte));
        self::assertSame(1, $this->boutonPostuler($carte));
    }

    public function testUneOffreEnvoyeeSansCvJointNAPlusDeBoutonPostuler(): void
    {
        $this->suivre(StatutCandidature::Envoyee);

        self::assertSame(0, $this->boutonPostuler($this->carte('/offres', $this->offreId)));
    }

    public function testLaPageDUneOffreAffichePareillementLeRepere(): void
    {
        $id = $this->suivre(StatutCandidature::Envoyee);

        $carte = $this->carte('/offres/'.$this->offreId, $this->offreId);

        $this->verifierRepere($carte, 'envoyee', 'Envoyée le '.self::DATE_ENVOI, $id);
        self::assertSame(0, $this->boutonPostuler($carte));
    }

    public function testLaPageDUneOffreSemblableAffichePareillementLeRepere(): void
    {
        $semblable = $this->offreSemblable();
        $id = $this->suivre(StatutCandidature::Envoyee, liee: false);

        $this->verifierRepere($this->carte('/offres/'.$semblable, $semblable), 'semblable', 'Ressemble à votre candidature du '.self::DATE_ENVOI, $id);
    }

    public function testLesFavorisAffichentLeRepere(): void
    {
        $id = $this->suivre(StatutCandidature::Envoyee);
        $this->em()->find(Offre::class, $this->offreId)->mettreEnFavori(new \DateTimeImmutable('2026-12-29'));
        $this->em()->flush();

        $this->verifierRepere($this->carte('/favoris', $this->offreId), 'envoyee', 'Envoyée le '.self::DATE_ENVOI, $id);
    }

    public function testLaPageDeLaCandidatureNAffichePasLeRepere(): void
    {
        $id = $this->suivre(StatutCandidature::Envoyee);
        $this->offreSemblable();

        $page = $this->client->request('GET', '/suivi/'.$id);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#offre-'.$this->offreId), 'la carte de l\'offre est bien là');
        self::assertCount(0, $page->filter('p[data-suivi]'));
    }
}
