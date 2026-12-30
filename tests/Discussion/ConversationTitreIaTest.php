<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Configuration\CoffreSecrets;
use App\Offre\EnregistreurOffres;
use App\Offre\OffreBrute;
use App\Tests\Support\FournisseurFactice;

/** R8 : le titre d'une conversation générale vient de l'IA (balise <titre>), nettoyé, borné, sans secret, demandé une seule fois. */
final class ConversationTitreIaTest extends BaseDiscussionTestCase
{
    private const BALISE = '<titre>';

    private function titreCourant(): ?string
    {
        return $this->titreDe($this->idCourante());
    }

    private function offreAcme(): int
    {
        $brute = new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, url: 'https://exemple.test/annonce/1', description: 'Vous développez des API PHP.');

        return (int) $this->service(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0]->getId();
    }

    private function commandeComplete(int $appel): string
    {
        return implode("\n", $this->lanceur->appels[$appel]['commande']);
    }

    public function testLeTitreDonneParClaudeEstRetenuEtLaBaliseRetireeDuTexteAffiche(): void
    {
        $this->monter(null, "<titre>Relances Acme Exemple</titre>\nVoici ma proposition.");

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame('Relances Acme Exemple', $this->titreCourant());
        $texte = $this->historique->messages()[1]->getTexte();
        self::assertStringContainsString('Voici ma proposition.', $texte);
        self::assertStringNotContainsString('titre>', $texte);
        self::assertStringNotContainsString('Relances Acme Exemple', $texte);
    }

    public function testLaBaliseEnFinDeReponseEstAussiLueEtRetiree(): void
    {
        $this->monter(null, "Voici ma proposition.\n<titre>Relances Acme Exemple</titre>");

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame('Relances Acme Exemple', $this->titreCourant());
        self::assertStringNotContainsString('titre>', $this->historique->messages()[1]->getTexte());
    }

    public function testUneReponseFaiteDeLaSeuleBaliseNAjouteAucuneBulleVide(): void
    {
        $this->monter(null, '<titre>Relances Acme Exemple</titre>');

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame(['utilisateur'], $this->roles());
        self::assertSame('Relances Acme Exemple', $this->titreCourant());
    }

    public function testSansBaliseLeTitreResteVide(): void
    {
        $this->monter(null, 'Voici ma proposition.');

        $this->discussion->envoyer('Quelles relances ?');

        self::assertNull($this->titreCourant());
    }

    public function testDansUneConversationDOffreLaBaliseEstRetireeSansChangerLeTitre(): void
    {
        $this->monter(null, "<titre>Un autre titre</titre>\nVoici ma proposition.");
        $this->historique->poserSujet('offre:'.$this->offreAcme());

        $this->discussion->envoyer('Cette offre me correspond-elle ?');

        self::assertSame('Développeur PHP · Acme', $this->titreCourant());
        self::assertStringNotContainsString('titre>', $this->historique->messages()[1]->getTexte());
        self::assertStringNotContainsString('Un autre titre', $this->texteEnBase());
    }

    public function testLeTitreEstNettoyeSansSautDeLigneNiEspacesEnTrop(): void
    {
        $this->monter(null, "<titre>  Relances \n\n  Acme   Exemple  </titre>\nOk.");

        $this->discussion->envoyer('Quelles relances ?');

        self::assertSame('Relances Acme Exemple', $this->titreCourant());
    }

    public function testLeTitreEstLimiteAQuatreVingtsCaracteres(): void
    {
        $this->monter(null, '<titre>'.str_repeat('é', 200).'</titre> Ok.');

        $this->discussion->envoyer('Quelles relances ?');

        $titre = (string) $this->titreCourant();
        self::assertNotSame('', $titre);
        self::assertLessThanOrEqual(80, mb_strlen($titre));
    }

    public function testUnTitreQuiContientUnSecretNEstPasConserve(): void
    {
        $this->service(CoffreSecrets::class)->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, self::JETON_FICTIF);
        $this->monter(null, '<titre>Clé '.self::JETON_FICTIF.'</titre> Ok.');

        $this->discussion->envoyer('Quelles relances ?');

        $enBase = implode("\n", array_map('strval', $this->em->getConnection()->fetchFirstColumn('SELECT COALESCE(titre, \'\') FROM discussion_session')));
        self::assertStringNotContainsString(self::JETON_FICTIF, $enBase);
    }

    public function testLaConsigneDeTitreEstEnvoyeeTantQuIlManqueEtPlusUneFoisDonne(): void
    {
        $this->monter(null, "<titre>Relances Acme Exemple</titre>\nVoici.");

        $this->discussion->envoyer('Premier message');
        $this->discussion->envoyer('Second message');

        self::assertStringContainsString(self::BALISE, $this->commandeComplete(0));
        self::assertStringNotContainsString(self::BALISE, $this->commandeComplete(1));
    }

    public function testLaConsigneDeTitreEstRenvoyeeSiLIANAPasEncoreDonneDeTitre(): void
    {
        $this->monter(null, 'Voici.');

        $this->discussion->envoyer('Premier message');
        $this->discussion->envoyer('Second message');

        self::assertStringContainsString(self::BALISE, $this->commandeComplete(0));
        self::assertStringContainsString(self::BALISE, $this->commandeComplete(1));
    }

    public function testLaConsigneDeTitreNEstJamaisEnvoyeePourUneOffre(): void
    {
        $this->monter(null, 'Voici.');
        $this->historique->poserSujet('offre:'.$this->offreAcme());

        $this->discussion->envoyer('Premier message');

        self::assertStringNotContainsString(self::BALISE, $this->commandeComplete(0));
    }

    public function testUnFournisseurSansMcpDonneLeTitreDansLeChampTitre(): void
    {
        $this->assembler(new FournisseurFactice([['reponse' => 'Bonjour Camille.', 'titre' => 'Relances Acme Exemple']], 'codex'));

        $this->discussion->envoyer('Bonjour');

        self::assertSame('Relances Acme Exemple', $this->titreCourant());
        self::assertSame('Bonjour Camille.', $this->historique->messages()[1]->getTexte());
    }

    public function testUnFournisseurSansMcpPeutOublierLeTitre(): void
    {
        $this->assembler(new FournisseurFactice([['reponse' => 'Bonjour Camille.']], 'codex'));

        $this->discussion->envoyer('Bonjour');

        self::assertNull($this->titreCourant());
        self::assertSame(['utilisateur', 'assistant'], $this->roles());
    }
}
