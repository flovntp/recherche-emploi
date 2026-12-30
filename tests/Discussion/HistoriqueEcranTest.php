<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Offre\Offre;
use App\Tests\Support\CompteurRequetes;
use Symfony\Component\DomCrawler\Crawler;

/** L'écran de l'historique : ordre, groupes, badge de la courante, titres échappés ou de repli, liens, état vide. */
final class HistoriqueEcranTest extends BaseContexteOffreTestCase
{
    private function ecran(): Crawler
    {
        $page = $this->client->request('GET', '/discussion/conversations');
        self::assertResponseIsSuccessful();

        return $page;
    }

    /** @return list<string> les titres affichés, dans l'ordre de l'écran */
    private function titres(?Crawler $page = null): array
    {
        return ($page ?? $this->ecran())->filter('li.disc-conversation .disc-nom')->each(static fn (Crawler $nom): string => trim($nom->text()));
    }

    /** Une conversation avec un message de l'utilisateur à cette date. */
    private function conversationDuJour(?string $titre, int $rang, string $date, ?string $sujet = null, string $premier = 'Question de Camille'): int
    {
        $id = $this->insererConversation($titre, $rang, $sujet);
        $this->insererMessage($id, 'utilisateur', $premier, $date);

        return $id;
    }

    private function ligne(Crawler $page, string $titre): Crawler
    {
        return $page->filter('li.disc-conversation')->reduce(static fn (Crawler $ligne): bool => trim($ligne->filter('.disc-nom')->text()) === $titre)->first();
    }

    public function testLesConversationsSontDansLOrdreDuDernierMessageLaPlusRecenteDAbord(): void
    {
        $this->conversationDuJour('Profil de Camille', 1, '2026-12-25 10:00:00');
        $this->conversationDuJour('Relances Acme Exemple', 2, '2026-12-27 10:00:00');
        $this->conversationDuJour('Événements', 3, '2026-12-26 10:00:00');

        self::assertSame(['Relances Acme Exemple', 'Événements', 'Profil de Camille'], $this->titres());
    }

    public function testLOrdreSuitLeDernierMessageEtPasLeRang(): void
    {
        $ancienne = $this->conversationDuJour('Profil de Camille', 1, '2026-12-25 10:00:00');
        $this->insererMessage($ancienne, 'assistant', 'Réponse tardive', '2026-12-28 10:00:00');
        $this->conversationDuJour('Relances Acme Exemple', 2, '2026-12-27 10:00:00');

        self::assertSame(['Profil de Camille', 'Relances Acme Exemple'], $this->titres());
    }

    public function testADateEgaleLaConversationCreeeEnDernierVientEnPremier(): void
    {
        $this->conversationDuJour('Première', 1, '2026-12-27 10:00:00');
        $this->conversationDuJour('Seconde', 2, '2026-12-27 10:00:00');

        self::assertSame(['Seconde', 'Première'], $this->titres());
    }

    public function testLesOffresEtCandidaturesSontSeparesDesAutresSujets(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');
        $this->conversationDuJour('Développeur PHP senior · Acme', 1, '2026-12-27 10:00:00', 'offre:'.$this->offre->getId());
        $this->conversationDuJour('Architecte IA · Globex', 2, '2026-12-26 10:00:00', 'candidature:'.$candidature->getId());
        $this->conversationDuJour('Mon profil', 3, '2026-12-25 10:00:00', 'page:profil');
        $this->conversationDuJour('Question libre', 4, '2026-12-24 10:00:00');

        $groupes = $this->ecran()->filter('section.disc-groupe');

        self::assertCount(2, $groupes);
        self::assertSame('Offres et candidatures', trim($groupes->eq(0)->filter('h3')->text()));
        self::assertSame(['Développeur PHP senior · Acme', 'Architecte IA · Globex'], $groupes->eq(0)->filter('.disc-nom')->each(static fn (Crawler $n): string => trim($n->text())));
        self::assertSame('Autres sujets', trim($groupes->eq(1)->filter('h3')->text()));
        self::assertSame(['Mon profil', 'Question libre'], $groupes->eq(1)->filter('.disc-nom')->each(static fn (Crawler $n): string => trim($n->text())));
    }

    public function testUnGroupeSansConversationNEstPasAffiche(): void
    {
        $this->conversationDuJour('Question libre', 1, '2026-12-24 10:00:00');

        $groupes = $this->ecran()->filter('section.disc-groupe h3');

        self::assertCount(1, $groupes);
        self::assertSame('Autres sujets', trim($groupes->text()));
    }

    public function testSeuleLaConversationCouranteAPorteLeBadgeEnCours(): void
    {
        $this->conversationDuJour('Profil de Camille', 1, '2026-12-27 10:00:00');
        $this->conversationDuJour('Relances Acme Exemple', 2, '2026-12-26 10:00:00');

        $page = $this->ecran();

        self::assertStringContainsString('En cours', $this->ligne($page, 'Relances Acme Exemple')->text());
        self::assertStringNotContainsString('En cours', $this->ligne($page, 'Profil de Camille')->text());
        self::assertCount(1, $page->filter('.badge'));
    }

    public function testLeTitreEstEchappe(): void
    {
        $this->conversationDuJour('<script>alert(1)</script>Acme', 1, '2026-12-27 10:00:00');

        $this->ecran();

        $html = $this->contenu();
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Acme', $html);
    }

    public function testLeLienVersLOffreOuLaCandidatureExisteTantQuElleExiste(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');
        $this->conversationDuJour('Offre Acme', 1, '2026-12-27 10:00:00', 'offre:'.$this->offre->getId());
        $this->conversationDuJour('Candidature Globex', 2, '2026-12-26 10:00:00', 'candidature:'.$candidature->getId());

        $page = $this->ecran();

        self::assertSame('/offres/'.$this->offre->getId(), $this->ligne($page, 'Offre Acme')->filter('a.voir')->attr('href'));
        self::assertSame('/suivi/'.$candidature->getId(), $this->ligne($page, 'Candidature Globex')->filter('a.voir')->attr('href'));
    }

    public function testLeLienDisparaitQuandLOffreEstSupprimeeMaisLaConversationReste(): void
    {
        $this->conversationDuJour('Offre Acme', 1, '2026-12-27 10:00:00', 'offre:'.$this->offre->getId());
        $this->em()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->em()->remove($this->em()->find(Offre::class, $this->offre->getId()));
        $this->em()->flush();
        $this->em()->clear();

        $page = $this->ecran();

        self::assertCount(1, $this->ligne($page, 'Offre Acme'));
        self::assertCount(0, $page->filter('a.voir'));
    }

    public function testUneConversationGeneraleNAPasDeLien(): void
    {
        $this->conversationDuJour('Mon profil', 1, '2026-12-27 10:00:00', 'page:profil');

        self::assertCount(0, $this->ecran()->filter('a.voir'));
    }

    public function testSansConversationLEcranDitQuIlNYADeDiscussion(): void
    {
        $page = $this->ecran();

        self::assertCount(0, $page->filter('li.disc-conversation'));
        self::assertStringContainsString('Aucune discussion', $page->filter('.vide')->text());
    }

    public function testUneConversationSansMessageNEstJamaisListee(): void
    {
        $this->insererConversation('Conversation vide', 1);
        $this->conversationDuJour('Relances Acme Exemple', 2, '2026-12-27 10:00:00');

        self::assertSame(['Relances Acme Exemple'], $this->titres());
    }

    public function testSeulesLesConversationsVidesDonnentLEtatVide(): void
    {
        $this->insererConversation('Conversation vide', 1);

        self::assertCount(0, $this->ecran()->filter('li.disc-conversation'));
    }

    public function testSansTitreLesSoixantePremiersCaracteresDuPremierMessageServentDeTitre(): void
    {
        $this->conversationDuJour(null, 1, '2026-12-27 10:00:00', premier: str_repeat('é', 100));

        self::assertSame([str_repeat('é', 60).'…'], $this->titres());
    }

    public function testUnPremierMessageDeSoixanteCaracteresNEstPasCoupe(): void
    {
        $this->conversationDuJour(null, 1, '2026-12-27 10:00:00', premier: str_repeat('a', 60));

        self::assertSame([str_repeat('a', 60)], $this->titres());
    }

    public function testLeRepliPrendLePremierMessageDeLUtilisateurPasLaReponseDeLIA(): void
    {
        $id = $this->insererConversation(null, 1);
        $this->insererMessage($id, 'assistant', 'Bonjour Camille !', '2026-12-27 10:00:00');
        $this->insererMessage($id, 'utilisateur', 'Quelle relance ?', '2026-12-27 10:01:00');
        $this->insererMessage($id, 'utilisateur', 'Une autre question', '2026-12-27 10:02:00');

        self::assertSame(['Quelle relance ?'], $this->titres());
    }

    public function testSansTitreNiMessageDeLUtilisateurLeTitreEstDiscussion(): void
    {
        $id = $this->insererConversation(null, 1);
        $this->insererMessage($id, 'assistant', 'Bonjour Camille !', '2026-12-27 10:00:00');

        self::assertSame(['Discussion'], $this->titres());
    }

    public function testUnTitreEnregistreRemplaceLeRepli(): void
    {
        $this->conversationDuJour('Relances Acme Exemple', 1, '2026-12-27 10:00:00', premier: 'Quelle relance ?');

        self::assertSame(['Relances Acme Exemple'], $this->titres());
    }

    public function testLeNombreDeRequetesNeDependPasDuNombreDeConversations(): void
    {
        $this->conversationsSurDesOffres(2);
        $this->ecran();
        $compteur = CompteurRequetes::installerSur($this->em()->getConnection());

        $pour2 = $compteur->pendant(fn () => $this->ecran());
        $this->conversationsSurDesOffres(8, 2);
        $pour10 = $compteur->pendant(fn () => $this->ecran());

        self::assertSame(10, $this->ecran()->filter('li.disc-conversation')->count());
        self::assertGreaterThan(0, $pour2, 'le compteur voit les requêtes');
        self::assertSame($pour2, $pour10, 'pas une requête par conversation');
    }

    /** @param int $depart nombre de conversations déjà créées par ce helper (pour numéroter les offres) */
    private function conversationsSurDesOffres(int $nombre, int $depart = 0): void
    {
        for ($i = $depart; $i < $depart + $nombre; ++$i) {
            $offre = $this->offreAvecAnnonce('Poste '.$i, 'Société '.$i, 'x'.$i, 'Annonce '.$i);
            $this->conversationDuJour('Poste '.$i.' · Société '.$i, 10 + $i, '2026-12-27 10:'.sprintf('%02d', $i).':00', 'offre:'.$offre->getId());
        }
    }
}
