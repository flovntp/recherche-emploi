<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\Discussion;
use App\Discussion\PageDiscussion;
use App\Discussion\RoleMessage;
use App\Offre\Offre;
use PHPUnit\Framework\Attributes\DataProvider;

/** Poser, remplacer, refuser et retirer un sujet (offre, candidature, page) : exclusion avec la variante, erreurs sans 500, panneau. */
final class SujetDiscussionTest extends BaseContexteOffreTestCase
{
    private function offreGlobex(): Offre
    {
        return $this->offreAvecAnnonce('Architecte IA', 'Globex', '2', 'Vous concevez des agents chez Globex.');
    }

    private function texteDuPanneau(): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->panneau()->filter('turbo-frame#discussion')->text());
    }

    /** @return list<string> les libellés des puces d'exemples affichées */
    private function puces(): array
    {
        return $this->panneau()->filter('.exemples-disc .puce')->each(static fn ($puce): string => trim($puce->text()));
    }

    /** @return iterable<string, array{string}> */
    public static function sujetsInvalides(): iterable
    {
        yield 'offre inexistante' => ['offre:99999'];
        yield 'candidature inexistante' => ['candidature:99999'];
        yield 'identifiant texte' => ['offre:abc'];
        yield 'identifiant négatif' => ['offre:-1'];
        yield 'page inconnue' => ['page:pirate'];
        yield 'vide' => [''];
        yield 'sans type' => ['12'];
        yield 'type inconnu' => ['metier:1'];
    }

    public function testPoserUneOffreEnregistreLeSujetRedirigeEtNAppellePasLIa(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertResponseStatusCodeSame(303);
        self::assertSame('/discussion', $this->cheminRedirige());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertSame([], $this->claude()->messages);
    }

    public function testPoserUneOffreSansCvAdapteSeFait(): void
    {
        $globex = $this->offreGlobex();

        $this->poserSujet('offre:'.$globex->getId());

        self::assertSame('offre:'.$globex->getId(), $this->sujetEnBase());
        self::assertNull($this->etatContexte()['variante_id']);
    }

    public function testPoserUneCandidatureSansOffreEnregistreLeSujet(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');

        $this->poserSujet('candidature:'.$candidature->getId());

        self::assertSame('candidature:'.$candidature->getId(), $this->sujetEnBase());
    }

    public function testPoserUnePageEnregistreLeSujet(): void
    {
        $this->poserSujet('page:profil');

        self::assertResponseStatusCodeSame(303);
        self::assertSame('page:profil', $this->sujetEnBase());
    }

    public function testToutesLesPagesDeLEnumSontAcceptees(): void
    {
        $refusees = [];
        foreach (PageDiscussion::cases() as $page) {
            $this->poserSujet('page:'.$page->value);
            if ('page:'.$page->value !== $this->sujetEnBase()) {
                $refusees[] = $page->value;
            }
        }

        self::assertSame([], $refusees);
    }

    #[DataProvider('sujetsInvalides')]
    public function testUnSujetInvalideLaisseLeContexteEtUneLigneDInformation(string $sujet): void
    {
        $this->poserSujet('page:profil');

        $this->poserSujet($sujet);

        self::assertResponseStatusCodeSame(303);
        self::assertSame('page:profil', $this->sujetEnBase());
        self::assertSame([RoleMessage::Information->value, Discussion::SUJET_INCONNU], $this->derniereLigne());
    }

    public function testUnSujetEnTableauNeFaitPasDErreur500(): void
    {
        $this->envoyerADiscussion('/contexte', ['sujet' => ['x']]);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->sujetEnBase());
        self::assertSame([RoleMessage::Information->value, Discussion::SUJET_INCONNU], $this->derniereLigne());
    }

    public function testUnSujetInvalideLaisseLaVarianteEnContexte(): void
    {
        $this->poserContexte();

        $this->poserSujet('offre:abc');

        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase(), 'le sujet de l\'offre du CV adapté est inchangé');
    }

    public function testUnJetonFauxNePoseAucunSujet(): void
    {
        $this->poserSujet('page:profil', 'jeton-faux');

        self::assertNull($this->sujetEnBase());
        self::assertSame([], $this->claude()->messages);
    }

    public function testPoserUneAutreOffreOuvreUneConversationSansLeCvAdapteDeLaPremiere(): void
    {
        $globex = $this->offreGlobex();
        $this->poserContexte();
        $premiere = $this->idCourante();
        // Sans message, elle serait effacée en changeant d'offre.
        $this->insererMessage($premiere, 'utilisateur', 'Question de Camille');

        $this->poserSujet('offre:'.$globex->getId());

        self::assertNotSame($premiere, $this->idCourante());
        self::assertNull($this->etatContexte()['variante_id'], 'le CV adapté reste à la conversation de la première offre');
        self::assertSame('offre:'.$globex->getId(), $this->sujetEnBase());
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetDe($premiere));
    }

    public function testPoserUneVarianteDonneLeSujetDeSonOffre(): void
    {
        $this->poserSujet('page:profil');

        $this->poserContexte();

        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
    }

    public function testPoserLOffreDeLaVarianteEnContexteGardeLaVariante(): void
    {
        $this->poserContexte();
        $conversation = $this->idCourante();

        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertSame($conversation, $this->idCourante());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase());
    }

    public function testReposerLeMemeSujetNeLeRendPasNeuf(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire();

        $this->poserSujet('page:profil');
        $this->ecrire('Encore une question.');

        self::assertSame('Encore une question.', $this->recu(1));
    }

    public function testRetirerLeContexteVideLeSujetEtGardeLeFil(): void
    {
        $this->poserSujet('page:profil');
        $this->historique()->ajouter(RoleMessage::Assistant, 'Bonjour Camille.');

        $this->retirerContexte();

        self::assertNull($this->sujetEnBase());
        self::assertSame(['assistant'], array_map(static fn ($m): string => $m->getRole()->value, $this->historique()->messages()));
    }

    public function testNouvelleDiscussionGardeLeSujetDeLaPage(): void
    {
        $this->poserSujet('page:profil');
        $this->ecrire();

        $this->nouvelleDiscussion();

        self::assertSame('page:profil', $this->sujetEnBase());
        self::assertSame([], $this->historique()->messages());
    }

    public function testUneOffreSupprimeeFaitDisparaitreLeSujetSansErreur(): void
    {
        $globex = $this->offreGlobex();
        $this->poserSujet('offre:'.$globex->getId());
        $this->em()->remove($this->em()->find(Offre::class, $globex->getId()));
        $this->em()->flush();
        $this->em()->clear();

        $texte = $this->texteDuPanneau();

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('À propos de', $texte);
    }

    public function testUneOffreSupprimeeNEnvoieAucunBlocALIa(): void
    {
        $globex = $this->offreGlobex();
        $this->poserSujet('offre:'.$globex->getId());
        $this->em()->remove($this->em()->find(Offre::class, $globex->getId()));
        $this->em()->flush();
        $this->em()->clear();

        $this->ecrire();

        self::assertStringNotContainsString('<contexte_offre>', $this->recu(0));
    }

    public function testLEtiquetteMontreLIntituleEtLEntrepriseDeLOffre(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertStringContainsString('À propos de : Développeur PHP senior · Acme', $this->texteDuPanneau());
    }

    public function testLEtiquetteDUnSujetOffreAUnBoutonDeRetrait(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertCount(1, $this->panneau()->filter('form[action$="/discussion/contexte/retirer"] input[name="_token"]'));
    }

    public function testLEtiquetteMontreLeLibelleDeLaPage(): void
    {
        $this->poserSujet('page:profil');

        self::assertStringContainsString('À propos de : page '.PageDiscussion::from('profil')->libelle(), $this->texteDuPanneau());
    }

    public function testLIntituleEstEchappeDansLEtiquetteDUneOffre(): void
    {
        $piege = $this->offreAvecAnnonce('<img src=x onerror=alert(1)>Dév', 'Acme', '3', 'Annonce.');
        $this->poserSujet('offre:'.$piege->getId());

        $this->panneau();

        self::assertStringNotContainsString('<img src=x', $this->contenu());
    }

    public function testLesExemplesDOffreSontAbsentsPourUnePage(): void
    {
        $this->poserSujet('page:profil');

        $puces = $this->puces();

        self::assertNotContains('Cette offre me correspond-elle ?', $puces);
        self::assertNotContains('Améliorer ma lettre', $puces);
    }

    public function testLesExemplesGenerauxRestentPourUnePageSiLeFilEstVide(): void
    {
        $this->poserSujet('page:profil');

        self::assertNotSame([], $this->puces());
    }

    public function testSansCvAdapteLExempleProposeLaConcordance(): void
    {
        $this->poserSujet('offre:'.$this->offreGlobex()->getId());

        $puces = $this->puces();

        self::assertContains('Cette offre me correspond-elle ?', $puces);
        self::assertNotContains('Améliorer ma lettre', $puces);
    }

    public function testAvecUnCvAdaptePourLOffreLExempleProposeLaLettre(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());

        $puces = $this->puces();

        self::assertContains('Améliorer ma lettre', $puces);
        self::assertNotContains('Cette offre me correspond-elle ?', $puces);
    }
}
