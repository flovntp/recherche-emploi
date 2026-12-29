<?php

declare(strict_types=1);

namespace App\Tests\Candidature;

use App\Candidature\Candidature;
use App\Candidature\DonneesCandidature;
use App\Candidature\MiseAJourCandidature;
use App\Candidature\OffreDejaSuivie;
use App\Offre\Offre;
use App\Offre\OffreSource;
use App\Tests\Support\BaseDeDonneesTestCase;

/** Une annonce collée (LinkedIn, par exemple) devient une offre « ajoutée à la main » liée à la candidature. */
final class AnnonceAjouteeALaMainTest extends BaseDeDonneesTestCase
{
    private const LIEN = 'https://www.linkedin.com/jobs/view/1234567890';
    private const ANNONCE = "Acme recrute un architecte IA.\nVous pilotez des projets d'IA générative pour des clients fictifs.";
    private const NOUVEAU_TEXTE = 'Nouveau texte complet de l\'annonce.';

    private function miseAJour(): MiseAJourCandidature
    {
        return self::getContainer()->get(MiseAJourCandidature::class);
    }

    private function donnees(?string $annonce = self::ANNONCE, string $entreprise = 'Acme', string $intitule = 'Architecte IA'): DonneesCandidature
    {
        $donnees = new DonneesCandidature();
        $donnees->entreprise = $entreprise;
        $donnees->intitule = $intitule;
        $donnees->lien = self::LIEN;
        $donnees->localisation = 'Lyon';
        $donnees->annonce = $annonce;

        return $donnees;
    }

    private function relire(Candidature $candidature): Candidature
    {
        $id = $candidature->getId();
        $this->em->clear();

        return $this->em->find(Candidature::class, $id);
    }

    private function nombreOffres(): int
    {
        return $this->em->getRepository(Offre::class)->count([]);
    }

    /** @return list<?string> ce que l'offre porte des champs qui suivent la candidature */
    private static function champsDe(Offre $offre): array
    {
        return [$offre->getEntreprise(), $offre->getIntitule(), $offre->getLieu(), $offre->getTexteComplet(), $offre->getLiens()->first()->getUrl()];
    }

    /**
     * Ce qu'une annonce collée ne change jamais dans une offre de la veille (l'enregistrement ne complète que les champs vides,
     * comme le texte entier ; l'adresse, l'entreprise et l'intitulé restent ceux de la source).
     *
     * @return list<?string>
     */
    private static function champsDeLaVeille(Offre $offre): array
    {
        return [$offre->getEntreprise(), $offre->getIntitule(), $offre->getLieu(), $offre->getLiens()->first()->getUrl()];
    }

    public function testUneAnnonceCreeUneOffreAjouteeALaMainLieeALaCandidature(): void
    {
        $candidature = $this->relire($this->miseAJour()->creer($this->donnees()));

        $offre = $candidature->getOffre();
        self::assertInstanceOf(Offre::class, $offre);
        self::assertTrue($offre->estAjouteeALaMain());
        self::assertSame(['Acme', 'Architecte IA', 'Lyon', self::ANNONCE, self::LIEN], self::champsDe($offre));
        self::assertSame(Offre::SOURCE_AJOUT, $offre->getLiens()->first()->getSource());
    }

    /** Une annonce de la longueur maximale acceptée à la saisie, reconnaissable à son dernier mot. */
    private static function annonceLaPlusLongue(string $fin): string
    {
        return str_repeat('é', DonneesCandidature::ANNONCE_MAX - mb_strlen($fin)).$fin;
    }

    public function testLaPlusLongueAnnonceAccepteeEstGardeeEntiereALaCreationPuisALaModification(): void
    {
        $creee = self::annonceLaPlusLongue(' TJM 510');
        $corrigee = self::annonceLaPlusLongue(' TJM 520');

        $candidature = $this->relire($this->miseAJour()->creer($this->donnees($creee)));
        self::assertSame($creee, $candidature->getOffre()->getTexteComplet());

        $this->miseAJour()->modifier($candidature, $this->donnees($corrigee));
        self::assertSame($corrigee, $this->relire($candidature)->getOffre()->getTexteComplet());
    }

    public function testUneOffreDeLaVeilleSansTexteRecoitLAnnonceColleeEntiere(): void
    {
        $this->offresEnregistrees(1);
        $donnees = $this->donneesDeLaVeille();
        $donnees->annonce = self::annonceLaPlusLongue(' TJM 510');

        $offre = $this->relire($this->miseAJour()->creer($donnees))->getOffre();

        self::assertFalse($offre->estAjouteeALaMain());
        self::assertSame($donnees->annonce, $offre->getTexteComplet());
    }

    public function testSansAnnonceAucuneOffreNEstCreee(): void
    {
        $candidature = $this->relire($this->miseAJour()->creer($this->donnees(null)));

        self::assertNull($candidature->getOffre());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testUneAnnonceBlancheNeCreePasDOffre(): void
    {
        $candidature = $this->relire($this->miseAJour()->creer($this->donnees("  \n ")));

        self::assertNull($candidature->getOffre());
        self::assertSame(0, $this->nombreOffres());
    }

    public function testUneAnnonceAjouteeALaModificationLieUneOffreALaCandidatureExistante(): void
    {
        $candidature = $this->miseAJour()->creer($this->donnees(null));

        $this->miseAJour()->modifier($candidature, $this->donnees());

        $offre = $this->relire($candidature)->getOffre();
        self::assertInstanceOf(Offre::class, $offre);
        self::assertTrue($offre->estAjouteeALaMain());
        self::assertSame(self::ANNONCE, $offre->getTexteComplet());
    }

    public function testLeTarifJournalierDeLAnnonceDevientLeSalaireDeLOffre(): void
    {
        $lu = $this->miseAJour()->creer($this->donnees(self::ANNONCE."\nTJM : 400 à 510 €"));
        $donnees = $this->donnees(self::ANNONCE."\nTJM : 510 €", 'Globex');
        $donnees->salaire = '520 €/jour';
        $saisi = $this->miseAJour()->creer($donnees);

        self::assertSame("400 – 510\u{A0}€/jour", $lu->getOffre()->getSalaireTexte());
        self::assertSame('520 €/jour', $saisi->getOffre()->getSalaireTexte(), 'le salaire donné passe avant le texte');
    }

    public function testUneOffreDejaCreeeMaisNonSuivieEstRetrouveeParSonEmpreinte(): void
    {
        $premiere = $this->miseAJour()->creer($this->donnees());
        $idOffre = $premiere->getOffre()->getId();
        $this->miseAJour()->supprimer($premiere);

        $seconde = $this->relire($this->miseAJour()->creer($this->donnees()));

        self::assertSame($idOffre, $seconde->getOffre()->getId());
        self::assertSame(1, $this->nombreOffres());
    }

    /** Les valeurs qui donnent la même empreinte que la première offre de offresEnregistrees(). */
    private function donneesDeLaVeille(): DonneesCandidature
    {
        $donnees = $this->donnees(self::ANNONCE, 'Entreprise 1', 'Développeur PHP 1');
        $donnees->localisation = Offre::REMOTE;

        return $donnees;
    }

    public function testUneOffreDeLaVeilleDeMemeEmpreinteNonSuivieEstRetrouveeSansEtreModifiee(): void
    {
        [$veille] = $this->offresEnregistrees(1);
        $avant = self::champsDeLaVeille($veille);

        $candidature = $this->relire($this->miseAJour()->creer($this->donneesDeLaVeille()));

        $offre = $candidature->getOffre();
        self::assertSame($veille->getId(), $offre->getId());
        self::assertFalse($offre->estAjouteeALaMain());
        self::assertSame($avant, self::champsDeLaVeille($offre));
        self::assertSame(self::LIEN, $offre->getLiens()->last()->getUrl(), 'l\'adresse collée s\'ajoute à celle de la source');
        self::assertCount(2, $offre->getLiens());
        self::assertSame(1, $this->nombreOffres());
    }

    public function testUneOffreDeLaVeilleDeMemeEmpreinteDejaSuivieRefuseLaCreation(): void
    {
        [$veille] = $this->offresEnregistrees(1);
        $this->miseAJour()->creer($this->donnees(null, 'Entreprise 1', 'Développeur PHP 1'), $veille);

        $this->expectException(OffreDejaSuivie::class);

        $this->miseAJour()->creer($this->donneesDeLaVeille());
    }

    public function testLesChampsDeLOffreAjouteeALaMainSuiventLaCandidature(): void
    {
        $candidature = $this->miseAJour()->creer($this->donnees());
        $idOffre = $candidature->getOffre()->getId();
        $corrigee = $this->donnees(self::NOUVEAU_TEXTE, 'Globex Exemple', 'Chef de projet IA');
        $corrigee->lien = 'https://exemple.test/annonce/corrigee';
        $corrigee->localisation = 'Paris';

        $this->miseAJour()->modifier($candidature, $corrigee);

        $offre = $this->relire($candidature)->getOffre();
        self::assertSame($idOffre, $offre->getId(), 'la même offre est corrigée, pas une nouvelle');
        self::assertSame(['Globex Exemple', 'Chef de projet IA', 'Paris', self::NOUVEAU_TEXTE, 'https://exemple.test/annonce/corrigee'], self::champsDe($offre));
        self::assertSame(1, $this->nombreOffres());
    }

    public function testUnTexteVideGardeLAncienTexteDeLOffre(): void
    {
        $candidature = $this->miseAJour()->creer($this->donnees());

        $this->miseAJour()->modifier($candidature, $this->donnees('', 'Globex Exemple'));

        $offre = $this->relire($candidature)->getOffre();
        self::assertSame(self::ANNONCE, $offre->getTexteComplet());
        self::assertSame('Globex Exemple', $offre->getEntreprise());
    }

    public function testUneOffreDeLaVeilleNeChangePasQuandLaCandidatureChange(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $candidature = $this->miseAJour()->creer($this->donnees(null, 'Entreprise 1', 'Développeur PHP 1'), $offre);
        $avant = self::champsDe($offre);

        $this->miseAJour()->modifier($candidature, $this->donnees('Texte qui ne doit pas entrer dans l\'offre.', 'Autre SA', 'Autre poste'));

        $apres = $this->relire($candidature)->getOffre();
        self::assertFalse($apres->estAjouteeALaMain());
        self::assertSame($avant, self::champsDe($apres));
    }

    public function testUneOffreDejaSuivieParUneAutreCandidatureRefuseLaCreationEtNeChangeRien(): void
    {
        $this->miseAJour()->creer($this->donnees());

        try {
            $this->miseAJour()->creer($this->donnees());
            self::fail('La même offre ne peut pas être suivie deux fois.');
        } catch (OffreDejaSuivie) {
        }

        $this->em->clear();
        self::assertSame(1, $this->em->getRepository(Candidature::class)->count([]));
        self::assertSame(1, $this->nombreOffres());
    }

    public function testUneOffreDejaSuivieParUneAutreCandidatureRefuseLaModificationEtNeChangeRien(): void
    {
        $this->miseAJour()->creer($this->donnees());
        $autre = $this->miseAJour()->creer($this->donnees(null, 'Globex Exemple', 'Chef de projet'));
        $echanges = $autre->getEchanges()->count();

        try {
            $this->miseAJour()->modifier($autre, $this->donnees());
            self::fail('La même offre ne peut pas être suivie deux fois.');
        } catch (OffreDejaSuivie) {
        }

        $relue = $this->relire($autre);
        self::assertNull($relue->getOffre());
        self::assertSame(['Globex Exemple', 'Chef de projet'], [$relue->getEntreprise(), $relue->getIntitule()]);
        self::assertSame($echanges, $relue->getEchanges()->count());
        self::assertSame(1, $this->nombreOffres());
    }

    public function testLesChampsNeSontVerrouillesQuePourUneOffreDeLaVeille(): void
    {
        [$veille] = $this->offresEnregistrees(1);
        $dansLaVeille = $this->miseAJour()->creer($this->donnees(null, 'Entreprise 1', 'Développeur PHP 1'), $veille);
        $ajoutee = $this->miseAJour()->creer($this->donnees());
        $sansOffre = $this->miseAJour()->creer($this->donnees(null, 'Globex', 'Autre'));
        $ids = [$dansLaVeille->getId(), $ajoutee->getId(), $sansOffre->getId()];
        $this->em->clear();

        $verrous = array_map(fn (int $id): bool => $this->em->find(Candidature::class, $id)->champsVerrouilles(), $ids);

        self::assertSame([true, false, false], $verrous);
    }

    public function testUneOffreALaFoisDeLaVeilleEtAjouteeNEstPasAjouteeALaMain(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $offre->ajouterLien(new OffreSource($offre, Offre::SOURCE_AJOUT, 'x1', self::LIEN, new \DateTimeImmutable('2026-12-27')));
        $this->em->flush();

        self::assertFalse($offre->estAjouteeALaMain());
    }

    public function testUneOffreSansLienNEstPasAjouteeALaMain(): void
    {
        $offre = new Offre('empreinte-sans-lien', 'Poste', new \DateTimeImmutable('2026-12-27'));

        self::assertFalse($offre->estAjouteeALaMain());
    }

    public function testUneOffreAvecSeulementDesLiensAjoutesEstAjouteeALaMain(): void
    {
        $offre = new Offre('empreinte-ajout', 'Poste', new \DateTimeImmutable('2026-12-27'));
        $offre->ajouterLien(new OffreSource($offre, Offre::SOURCE_AJOUT, 'a1', self::LIEN, new \DateTimeImmutable('2026-12-27')));

        self::assertTrue($offre->estAjouteeALaMain());
    }
}
