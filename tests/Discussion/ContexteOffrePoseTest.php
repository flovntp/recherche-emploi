<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Discussion\RoleMessage;
use App\Offre\Offre;

/** Poser, retirer et afficher le contexte d'une offre : routes, jeton, variante inconnue, étiquette, exemples, bouton de Postuler. */
final class ContexteOffrePoseTest extends BaseContexteOffreTestCase
{
    private function etiquette(): int
    {
        return $this->panneau()->filter('form[action$="/discussion/contexte/retirer"]')->count();
    }

    public function testPoserLeContexteRedirigeVersLaDiscussionSansAppelerLIa(): void
    {
        $this->poserContexte();

        self::assertResponseStatusCodeSame(303);
        self::assertSame('/discussion', $this->cheminRedirige());
        self::assertSame([], $this->claude()->messages);
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
        self::assertNull($this->etatContexte()['contexte_envoye'], 'rien n\'est encore parti vers l\'IA');
    }

    public function testPoserLeContexteOuvreLaConversationDeLOffreEtGardeLAncienFilAilleurs(): void
    {
        $this->historique()->ajouter(RoleMessage::Assistant, 'Bonjour Camille, voici le fil.');
        $ancienne = $this->idCourante();

        $this->poserContexte();

        self::assertSame([], $this->historique()->messages(), 'la conversation de l\'offre est vide');
        self::assertNotSame($ancienne, $this->idCourante());
        self::assertSame(['Bonjour Camille, voici le fil.'], $this->textesDe($ancienne));
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase(), 'le CV adapté garde le sujet de l\'offre');
    }

    public function testUneVarianteInconnuePoseRienEtLaisseUneLigneDInformation(): void
    {
        $this->envoyerADiscussion('/contexte', ['variante' => '99999']);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->etatContexte()['variante_id']);
        $messages = $this->historique()->messages();
        self::assertNotSame([], $messages);
        self::assertSame(RoleMessage::Information, $messages[array_key_last($messages)]->getRole());
        self::assertNotSame('', trim($messages[array_key_last($messages)]->getTexte()));
        self::assertSame(0, $this->etiquette());
    }

    public function testUnJetonFauxNePoseRien(): void
    {
        $this->poserContexte(null, 'jeton-faux');

        self::assertNull($this->etatContexte()['variante_id']);
        self::assertSame([], $this->claude()->messages);
        self::assertSame(0, $this->etiquette());
    }

    public function testRetirerLeContexteDUneOffreAvecDesMessagesRangeLaConversationEtOuvreUneGeneraleVide(): void
    {
        $this->poserContexte();
        $this->historique()->ajouter(RoleMessage::Assistant, 'Bonjour Camille.');
        $rangee = $this->idCourante();

        $this->retirerContexte();

        self::assertResponseStatusCodeSame(303);
        self::assertSame('/discussion', $this->cheminRedirige());
        self::assertNotSame($rangee, $this->idCourante());
        self::assertNull($this->etatContexte()['variante_id']);
        self::assertNull($this->sujetEnBase());
        self::assertSame([], $this->historique()->messages());
        self::assertSame(['Bonjour Camille.'], $this->textesDe($rangee), 'l\'ancienne conversation est gardée avec son fil');
        self::assertSame([], $this->claude()->messages, 'retirer n\'appelle pas l\'IA');
    }

    public function testRetirerAvecUnJetonFauxLaisseLeContexte(): void
    {
        $this->poserContexte();

        $this->retirerContexte('jeton-faux');

        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id']);
    }

    public function testAvecUnContexteLEtiquetteEtLeBoutonDeRetraitSontAffiches(): void
    {
        $this->poserContexte();

        $page = $this->panneau();

        self::assertStringContainsString('À propos de', $page->filter('turbo-frame#discussion')->text());
        self::assertStringContainsString('Développeur PHP senior', $page->filter('turbo-frame#discussion')->text());
        self::assertCount(1, $page->filter('form[action$="/discussion/contexte/retirer"] input[name="_token"]'));
    }

    public function testSansContexteNiEtiquetteNiBoutonDeRetrait(): void
    {
        $page = $this->panneau();

        self::assertStringNotContainsString('À propos de', $page->filter('turbo-frame#discussion')->text());
        self::assertCount(0, $page->filter('form[action$="/discussion/contexte/retirer"]'));
    }

    public function testLIntituleDeLOffreEstEchappeDansLEtiquette(): void
    {
        $piege = $this->offreAvecAnnonce('<img src=x onerror=alert(1)>Dév PHP', 'Acme', '2', 'Annonce.');
        $this->poserContexte($this->varianteDe($piege));

        $this->panneau();

        $html = $this->contenu();
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString(htmlspecialchars($piege->getIntitule(), \ENT_QUOTES), $html);
    }

    public function testUnContexteNeufAfficheLesExemplesDeLOffrePuisPlusRienUneFoisLeMessageEnvoye(): void
    {
        $this->poserContexte();

        $exemples = $this->panneau()->filter('.exemples-disc [data-texte]');

        self::assertGreaterThan(0, $exemples->count());
        $textes = $exemples->each(static fn ($e): string => (string) $e->attr('data-texte'));
        self::assertNotContains('Relance Acme Exemple le 4 janvier', $textes, 'les exemples généraux sont remplacés');

        $this->ecrire();

        self::assertCount(0, $this->panneau()->filter('.exemples-disc'));
    }

    public function testNouvelleDiscussionGardeLeCvAdapteMaisPasLEmpreinteNiLeFil(): void
    {
        $this->poserContexte();
        $this->ecrire();
        self::assertNotNull($this->etatContexte()['contexte_envoye']);
        $rangee = $this->idCourante();

        $this->nouvelleDiscussion();

        self::assertNotSame($rangee, $this->idCourante());
        self::assertSame((string) $this->variante->getId(), (string) $this->etatContexte()['variante_id'], 'même CV adapté');
        self::assertSame('offre:'.$this->offre->getId(), $this->sujetEnBase(), 'même sujet');
        self::assertNull($this->etatContexte()['contexte_envoye']);
        self::assertSame([], $this->historique()->messages());
        self::assertNotSame([], $this->textesDe($rangee), 'rien n\'est effacé');
        self::assertSame(1, $this->etiquette());
    }

    public function testUneVarianteSupprimeeLaisseLOffreEnSujetSansLeCvNiErreur(): void
    {
        $this->poserContexte();
        $connexion = $this->em()->getConnection();
        $connexion->executeStatement('PRAGMA foreign_keys = ON');
        $connexion->executeStatement('DELETE FROM variante_cv WHERE id = ?', [$this->variante->getId()]);
        $this->em()->clear();

        $this->panneau();

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->etiquette(), 'le sujet « offre:ID » reste : seule la variante a disparu');
        $this->ecrire();
        self::assertStringNotContainsString('Ma lettre fictive pour Acme.', $this->recu(0));
    }

    public function testUneOffreSupprimeeFaitDisparaitreLeContexteSansErreur(): void
    {
        $this->poserContexte();
        $this->em()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->em()->remove($this->em()->find(Offre::class, $this->offre->getId()));
        $this->em()->flush();
        $this->em()->clear();

        $this->panneau();

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->etiquette());
        $this->ecrire();
        self::assertFalse($this->contientLeBloc(0));
    }

    public function testLeBoutonEnDiscuterEstDansLeCadrePostulerDesQuUneVarianteExiste(): void
    {
        $page = $this->client->request('GET', '/offres/'.$this->offre->getId().'/postuler?metier='.$this->metier->getId());

        $cadre = $this->cadre($page, $this->offre);

        self::assertStringContainsString('En discuter avec l\'IA', $cadre->text());
        self::assertCount(1, $cadre->filter('form[action$="/discussion/contexte"]'));
        self::assertSame((string) $this->variante->getId(), $cadre->filter('form[action$="/discussion/contexte"] input[name="variante"]')->attr('value'));
    }

    public function testLeBoutonEnDiscuterEstAbsentSansVariante(): void
    {
        $autre = $this->offreAvecAnnonce('Architecte IA', 'Globex', '3', 'Annonce.');

        $page = $this->client->request('GET', '/offres/'.$autre->getId().'/postuler?metier='.$this->metier->getId());

        $cadre = $this->cadre($page, $autre);
        self::assertStringNotContainsString('En discuter avec l\'IA', $cadre->text());
        self::assertCount(0, $cadre->filter('form[action$="/discussion/contexte"]'));
    }
}
