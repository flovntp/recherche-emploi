<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Mcp\Outil\OutilsProfil;
use App\Mcp\Proposition\EtatProposition;
use App\Mcp\Proposition\PropositionEcriture;
use App\Profil\Profil;
use App\Tests\Support\CvFictif;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Un CV déposé dans la discussion : le texte part à l'IA, qui propose le profil (à confirmer) et pose ses questions dans le fil. */
final class DiscussionCvTest extends BaseDiscussionTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = sys_get_temp_dir().'/vntp-disc-cv-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dossier.'/*') ?: []);
        rmdir($this->dossier);
        parent::tearDown();
    }

    private function fichier(string $contenu, string $nom = 'CV_Camille.pdf'): UploadedFile
    {
        $chemin = $this->dossier.'/'.bin2hex(random_bytes(3)).'.pdf';
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, 'application/pdf', null, true);
    }

    public function testUnCvFictifDonneUneCarteDeProfilEtDesQuestionsDansLeFil(): void
    {
        $this->monter(
            fn () => $this->service(OutilsProfil::class)->proposerModificationProfil(titre: 'Développeuse PHP Symfony', accroche: 'Développeuse back-end chez Acme.'),
            "J'ai préparé votre profil, à confirmer dans la carte.\nQuestion 1 sur 3 : quelle ville visez-vous ?",
        );

        $this->discussion->deposerCv($this->fichier(CvFictif::contenu()));

        self::assertSame(['cv', 'assistant', 'proposition'], $this->roles());
        self::assertSame('CV déposé : CV_Camille.pdf', $this->historique->messages()[0]->getTexte());
        self::assertStringContainsString('Question 1 sur 3', $this->historique->messages()[1]->getTexte());
        $entree = $this->lanceur->appels[0]['entree'];
        self::assertStringContainsString('proposer_modification_profil', $entree);
        self::assertStringContainsString('Camille Exemple', $entree, 'le texte du PDF est envoyé à l\'IA');
        self::assertStringContainsString('<cv>', $entree);
        self::assertStringNotContainsString('Acme - Developpeuse', $this->texteEnBase(), 'le texte du CV n\'est pas conservé dans le fil');
        $this->em->clear();
        self::assertNull($this->em->find(Profil::class, Profil::ID_UNIQUE), 'le profil n\'est pas écrit avant confirmation');
        self::assertSame(EtatProposition::EnAttente, $this->em->find(PropositionEcriture::class, $this->numeroProposition())->getEtat());
    }

    public function testUnFichierQuiNEstPasUnPdfOuTropGrosEstRefuseSansAppelDeLIA(): void
    {
        $this->monter();

        $this->discussion->deposerCv($this->fichier('Ceci n\'est pas un PDF.', 'faux.pdf'));
        $this->discussion->deposerCv($this->fichier('%PDF-1.4'.str_repeat('x', 5 * 1024 * 1024 + 1)));

        self::assertSame(['information', 'information'], $this->roles());
        self::assertStringContainsString('pas un PDF', $this->historique->messages()[0]->getTexte());
        self::assertStringContainsString('5 Mo', $this->historique->messages()[1]->getTexte());
        self::assertSame([], $this->lanceur->appels);
    }

    public function testLeNomDuFichierEstNettoye(): void
    {
        $this->monter();

        $this->discussion->deposerCv($this->fichier(CvFictif::contenu(), '../../<script>alert(1)</script>.pdf'));

        $texte = $this->historique->messages()[0]->getTexte();
        self::assertStringStartsWith('CV déposé : ', $texte);
        self::assertSame(0, preg_match('/[<>\/\\\\]/', $texte), 'ni balise ni chemin dans le nom affiché');
    }
}
