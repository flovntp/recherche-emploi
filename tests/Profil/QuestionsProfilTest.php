<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Ia\ErreurFournisseur;
use App\Profil\AppliqueurCorrections;
use App\Profil\AssistantQuestions;
use App\Profil\ErreurProfil;
use App\Profil\GenerateurQuestions;
use App\Profil\Profil;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use App\Profil\QuestionProfil;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\TestCase;

final class QuestionsProfilTest extends TestCase
{
    private function profilCamille(): Profil
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, ProfilTest::donneesCamille());

        return $profil;
    }

    public function testGenereLesQuestionsCiblees(): void
    {
        $profil = $this->profilCamille();
        $ia = new FournisseurFactice([['questions' => [
            ['texte' => 'Quelle est la date de fin chez Acme ?', 'champ' => 'dates', 'experience' => 0],
            ['texte' => 'Quel périmètre ?', 'champ' => 'perimetre', 'experience' => 7],
            ['texte' => 'Quelles langues parlez-vous ?', 'champ' => 'langues', 'experience' => null],
        ]]]);

        $nombre = (new GenerateurQuestions(Montage::registre($ia), new ProfilExporteur()))->generer($profil);

        self::assertSame(2, $nombre, 'une question sur une expérience inexistante est écartée');
        self::assertStringContainsString('Acme', $ia->prompts[0]);
        self::assertSame('dates', $profil->questionEnAttente()?->getChamp());
        self::assertSame(2, $profil->nombreQuestionsEnAttente());
    }

    public function testRepondreEnrichitLeProfilEtPasseALaSuivante(): void
    {
        $profil = $this->profilCamille();
        $profil->addQuestion(new QuestionProfil('Date de fin chez Acme ?', 'dates', $profil->getExperiences()->first(), 0));
        $profil->addQuestion(new QuestionProfil('Langues ?', 'langues', null, 1));
        $ia = new FournisseurFactice([['corrections' => [['champ' => 'fin', 'valeur' => '2023-06']]]]);
        $assistant = $this->assistant($ia);

        $question = $profil->questionEnAttente();
        self::assertNotNull($question);
        $modifies = $assistant->repondre($profil, $question, 'Fin juin 2023');

        self::assertSame(1, $modifies);
        self::assertSame('2023-06', $profil->getExperiences()->first()->getFin());
        self::assertSame(QuestionProfil::REPONDUE, $question->getStatut());
        self::assertStringContainsString('Fin juin 2023', $ia->prompts[0]);
        self::assertSame('Langues ?', $profil->questionEnAttente()?->getTexte());
    }

    public function testPasserNeChangeRienAuProfil(): void
    {
        $profil = $this->profilCamille();
        $profil->addQuestion(new QuestionProfil('Langues ?', 'langues'));
        $question = $profil->questionEnAttente();
        self::assertNotNull($question);

        $this->assistant(new FournisseurFactice())->passer($question);

        self::assertSame(QuestionProfil::PASSEE, $question->getStatut());
        self::assertNull($profil->questionEnAttente());
    }

    public function testUneReponseVideOuUneQuestionDejaTraiteeEstRefusee(): void
    {
        $profil = $this->profilCamille();
        $question = new QuestionProfil('Langues ?', 'langues');
        $profil->addQuestion($question);
        $assistant = $this->assistant(new FournisseurFactice());

        try {
            $assistant->repondre($profil, $question, '   ');
            self::fail('Une réponse vide doit être refusée.');
        } catch (ErreurProfil $e) {
            self::assertStringContainsString('Écrivez une réponse', $e->getMessage());
        }

        $question->marquerPassee();
        $this->expectException(ErreurProfil::class);
        $assistant->repondre($profil, $question, 'Anglais courant');
    }

    public function testUneErreurDeLIaLaisseLaQuestionEnAttente(): void
    {
        $profil = $this->profilCamille();
        $question = new QuestionProfil('Langues ?', 'langues');
        $profil->addQuestion($question);
        $ia = new FournisseurFactice([ErreurFournisseur::delaiDepasse('Fournisseur factice', 180)]);

        try {
            $this->assistant($ia)->repondre($profil, $question, 'Anglais courant');
            self::fail('L\'erreur du fournisseur doit remonter.');
        } catch (ErreurFournisseur) {
            self::assertSame(QuestionProfil::EN_ATTENTE, $question->getStatut());
        }
    }

    private function assistant(FournisseurFactice $ia): AssistantQuestions
    {
        return new AssistantQuestions(Montage::registre($ia), new ProfilExporteur(), new AppliqueurCorrections(), Montage::stockProfil());
    }
}
