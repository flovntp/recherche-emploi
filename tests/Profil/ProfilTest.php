<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Profil\AppliqueurCorrections;
use App\Profil\Experience;
use App\Profil\Form\EnregistrementsTransformer;
use App\Profil\Form\ListeTransformer;
use App\Profil\Normalisation;
use App\Profil\Profil;
use App\Profil\ProfilExporteur;
use App\Profil\ProfilHydrateur;
use PHPUnit\Framework\TestCase;

final class ProfilTest extends TestCase
{
    /** @return array<string, mixed> */
    public static function donneesCamille(): array
    {
        return [
            'identite' => ['nom' => ' Camille Exemple ', 'titre' => 'Développeuse PHP', 'ville' => 'Exempleville'],
            'resume' => 'Développeuse back-end.',
            'experiences' => [
                ['poste' => 'Développeuse back-end', 'entreprise' => 'Acme', 'debut' => '2019-03', 'fin' => null, 'resultats' => ['Facturation migrée'], 'technologies' => 'PHP, Symfony'],
                'pas un tableau',
            ],
            'competences' => ['PHP', 'php', 'Doctrine', ''],
            'formations' => [['intitule' => 'Master informatique', 'etablissement' => 'Université Exemple'], ['intitule' => '']],
            'langues' => [['langue' => 'Français', 'niveau' => 'natif']],
        ];
    }

    public function testHydrateLeProfilEtNettoieLesValeurs(): void
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, self::donneesCamille());

        self::assertSame('Camille Exemple', $profil->getNomComplet());
        self::assertSame(['PHP', 'Doctrine'], $profil->getCompetences());
        self::assertSame([['intitule' => 'Master informatique', 'etablissement' => 'Université Exemple', 'annee' => '']], $profil->getFormations());
        self::assertCount(1, $profil->getExperiences());
        $experience = $profil->getExperiences()->first();
        self::assertInstanceOf(Experience::class, $experience);
        self::assertSame(['PHP', 'Symfony'], $experience->getTechnologies());
        self::assertNull($experience->getFin());
        self::assertSame($profil, $experience->getProfil());
    }

    public function testReHydraterRemplaceLesExperiences(): void
    {
        $profil = new Profil();
        $hydrateur = new ProfilHydrateur();
        $hydrateur->appliquer($profil, self::donneesCamille());
        $hydrateur->appliquer($profil, ['experiences' => [['poste' => 'Autre'], ['poste' => 'Encore']]]);

        self::assertCount(2, $profil->getExperiences());
        self::assertNull($profil->getNomComplet());
    }

    public function testExportNumeroteLesExperiences(): void
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, self::donneesCamille());
        $export = (new ProfilExporteur())->exporter($profil);

        self::assertSame('Acme', $export['experiences'][0]['entreprise']);
        self::assertSame('Camille Exemple', $export['identite']['nom']);
        self::assertArrayNotHasKey('email', $export['identite'], 'les coordonnées ne partent pas dans les prompts');
    }

    public function testCorrectifsSurUneExperience(): void
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, self::donneesCamille());
        $experience = $profil->getExperiences()->first();

        $modifies = (new AppliqueurCorrections())->appliquer($profil, $experience, [
            ['champ' => 'fin', 'valeur' => '2023-06'],
            ['champ' => 'perimetre', 'valeur' => 'Équipe de 4 personnes'],
            ['champ' => 'resultats', 'valeur' => ['Facturation migrée', 'Délai de traitement divisé par 3']],
            ['champ' => 'technologies', 'valeur' => 'Doctrine, symfony'],
            ['champ' => 'salaire', 'valeur' => '1 000 000'],
            ['champ' => 'poste', 'valeur' => ''],
            'pas une correction',
        ]);

        self::assertSame(4, $modifies);
        self::assertSame('2023-06', $experience->getFin());
        self::assertSame('Équipe de 4 personnes', $experience->getPerimetre());
        self::assertSame(['Facturation migrée', 'Délai de traitement divisé par 3'], $experience->getResultats());
        self::assertSame(['PHP', 'Symfony', 'Doctrine'], $experience->getTechnologies());
        self::assertSame('Développeuse back-end', $experience->getPoste());
    }

    public function testCorrectifsSurLeProfilGeneral(): void
    {
        $profil = new Profil();
        (new ProfilHydrateur())->appliquer($profil, self::donneesCamille());

        $modifies = (new AppliqueurCorrections())->appliquer($profil, null, [
            ['champ' => 'competences', 'valeur' => ['Twig']],
            ['champ' => 'langues', 'valeur' => [['langue' => 'Anglais', 'niveau' => 'courant'], ['langue' => 'Français', 'niveau' => 'natif']]],
            ['champ' => 'resume', 'valeur' => 'Nouveau résumé'],
            ['champ' => 'perimetre', 'valeur' => 'ignoré hors expérience'],
        ]);

        self::assertSame(3, $modifies);
        self::assertSame(['PHP', 'Doctrine', 'Twig'], $profil->getCompetences());
        self::assertCount(2, $profil->getLangues());
        self::assertSame('Nouveau résumé', $profil->getResume());
    }

    public function testTransformersDeFormulaire(): void
    {
        $formations = new EnregistrementsTransformer(['intitule', 'etablissement', 'annee']);
        $liste = $formations->reverseTransform("Master | Université Exemple | 2018\nLicence\n\n");

        self::assertSame([
            ['intitule' => 'Master', 'etablissement' => 'Université Exemple', 'annee' => '2018'],
            ['intitule' => 'Licence', 'etablissement' => '', 'annee' => ''],
        ], $liste);
        self::assertSame("Master | Université Exemple | 2018\nLicence", $formations->transform($liste));

        self::assertSame(['PHP', 'Symfony'], (new ListeTransformer(Normalisation::PAR_VIRGULE))->reverseTransform("PHP,\nSymfony, php"));
        self::assertSame('a, b', (new ListeTransformer(Normalisation::PAR_VIRGULE))->transform(['a', 'b']));
    }
}
