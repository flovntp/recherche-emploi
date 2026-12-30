<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Offre\Offre;

/** R8 : le titre d'une conversation d'offre ou de candidature est « intitulé · entreprise », gardé même si l'offre disparaît. */
final class ConversationTitreOffreTest extends BaseContexteOffreTestCase
{
    private function supprimerOffre(Offre $offre): void
    {
        $this->em()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->em()->remove($this->em()->find(Offre::class, $offre->getId()));
        $this->em()->flush();
        $this->em()->clear();
    }

    public function testLeTitreDUneOffreEstIntituleEtEntreprise(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertSame('Développeur PHP senior · Acme', $this->titreDe($this->idCourante()));
    }

    public function testLeTitreDUneCandidatureEstIntituleEtEntreprise(): void
    {
        $candidature = $this->candidature(null, entreprise: 'Globex', intitule: 'Architecte IA');

        $this->poserSujet('candidature:'.$candidature->getId());

        self::assertSame('Architecte IA · Globex', $this->titreDe($this->idCourante()));
    }

    public function testLeTitreDUnCvAdapteEstCeluiDeSonOffre(): void
    {
        $this->poserContexte();

        self::assertSame('Développeur PHP senior · Acme', $this->titreDe($this->idCourante()));
    }

    public function testLeTitreEstRafraichiQuandLeSujetEstReposeApresUnChangementDeLIntitule(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire();
        $this->em()->getConnection()->executeStatement('UPDATE offre SET intitule = ? WHERE id = ?', ['Architecte PHP', $this->offre->getId()]);
        $this->em()->clear();

        $this->poserSujet('offre:'.$this->offre->getId());

        self::assertSame('Architecte PHP · Acme', $this->titreDe($this->idCourante()));
    }

    public function testLeTitreResteLisibleApresLaSuppressionDeLOffre(): void
    {
        $this->poserSujet('offre:'.$this->offre->getId());
        $this->ecrire('Message sur Acme.');
        $conversation = $this->idCourante();

        $this->supprimerOffre($this->offre);

        self::assertSame('Développeur PHP senior · Acme', $this->titreDe($conversation));
        self::assertSame(['Message sur Acme.'], array_slice($this->textesDe($conversation), 0, 1), 'le fil est gardé');
    }

    public function testUneConversationGeneraleNAPasDeTitreAvantLaReponseDeLIA(): void
    {
        $this->poserSujet('page:profil');

        self::assertNull($this->titreDe($this->idCourante()));
    }
}
