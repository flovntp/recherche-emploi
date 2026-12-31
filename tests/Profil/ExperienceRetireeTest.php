<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Profil\AppliqueurCorrections;
use App\Profil\AssistantQuestions;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use App\Profil\QuestionProfil;
use App\Profil\StockProfil;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;

/** SQLite n'applique pas « ON DELETE SET NULL » : la question ne doit pas viser une expérience disparue. */
final class ExperienceRetireeTest extends BaseDeDonneesTestCase
{
    private function stock(): StockProfil
    {
        return new StockProfil($this->em);
    }

    /** Une question sur la première expérience, puis cette expérience retirée du profil : tout est enregistré, puis relu. */
    private function retirerLExperienceDeLaQuestion(): void
    {
        $profil = $this->stock()->charger();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());
        $profil->addQuestion(new QuestionProfil('Date de fin chez Acme ?', 'dates', $profil->getExperiences()->first()));
        $this->stock()->enregistrer();
        $this->em->clear();

        $profil = $this->stock()->charger();
        $profil->removeExperience($profil->getExperiences()->first());
        $this->stock()->enregistrer();
        $this->em->clear();
    }

    public function testLaQuestionNeVisePlusLExperienceRetiree(): void
    {
        $this->retirerLExperienceDeLaQuestion();

        $question = $this->stock()->charger()->questionEnAttente();

        self::assertNotNull($question, 'la question reste posée');
        self::assertNull($question->getExperience());
    }

    public function testOnPeutEncoreRepondreALaQuestion(): void
    {
        $this->retirerLExperienceDeLaQuestion();
        $profil = $this->stock()->charger();
        $question = $profil->questionEnAttente();
        self::assertNotNull($question);
        $assistant = new AssistantQuestions(
            Montage::registre(new FournisseurFactice([['corrections' => []]])),
            new ProfilExporteur(),
            new AppliqueurCorrections(),
            $this->stock(),
        );

        $assistant->repondre($profil, $question, 'Fin juin 2023');

        self::assertSame(QuestionProfil::REPONDUE, $question->getStatut());
    }
}
