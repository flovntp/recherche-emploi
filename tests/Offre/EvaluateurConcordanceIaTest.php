<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Ia\ErreurFournisseur;
use App\Offre\Concordance\AnalyseConcordance;
use App\Offre\Concordance\LecteurAnalyses;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Profil\Profil;
use App\Recherche\Recherche;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\ReponsesConcordance;
use PHPUnit\Framework\Attributes\DataProvider;

/** Concordance calculée par l'IA (fournisseur factice, SQLite en mémoire) : lots, bornes, pannes. */
final class EvaluateurConcordanceIaTest extends BaseDeDonneesTestCase
{
    #[DataProvider('niveaux')]
    public function testNiveauSelonLeScore(int $score, string $niveau): void
    {
        $analyse = new AnalyseConcordance(new Offre('empreinte-fictive', 'Développeur PHP', new \DateTimeImmutable('2026-12-27')), new \DateTimeImmutable('2026-12-27'));
        $analyse->remplacer($score, [], [], [], 'profil', new \DateTimeImmutable('2026-12-27'));

        self::assertSame($niveau, $analyse->getNiveau());
    }

    /** @return iterable<string, array{int, string}> */
    public static function niveaux(): iterable
    {
        yield '74' => [74, 'moyenne'];
        yield '75' => [75, 'forte'];
        yield '49' => [49, 'faible'];
        yield '50' => [50, 'moyenne'];
    }

    public function testUnLotDeSeptOffresFaitDeuxAppels(): void
    {
        $offres = $this->offresEnregistrees(7);
        $fournisseur = new FournisseurFactice([ReponsesConcordance::pour(array_slice($offres, 0, 5)), ReponsesConcordance::pour(array_slice($offres, 5))]);

        $this->evaluateurIa($fournisseur)->evaluer(new Recherche(), $offres);

        self::assertCount(2, $fournisseur->prompts);
        self::assertCount(7, $this->analyses()->toutes());
        self::assertStringContainsString('Camille Fictive', $fournisseur->prompts[0], 'le profil est dans le prompt');
        self::assertStringContainsString('Entreprise 1', $fournisseur->prompts[0]);
        self::assertStringNotContainsString('Entreprise 6', $fournisseur->prompts[0], 'la sixième offre est dans le second lot');
        self::assertStringContainsString('Entreprise 6', $fournisseur->prompts[1]);
    }

    public function testLesOffresDejaAnalyseesNeSontPasRenvoyees(): void
    {
        $offres = $this->offresEnregistrees(2);
        $fournisseur = new FournisseurFactice([ReponsesConcordance::pour([$offres[0]])]);
        $evaluateur = $this->evaluateurIa($fournisseur);
        $evaluateur->evaluer(new Recherche(), [$offres[0]]);

        $fournisseur->prompts = [];
        $fournisseur2 = new FournisseurFactice([ReponsesConcordance::pour([$offres[1]])]);
        $this->evaluateurIa($fournisseur2)->evaluer(new Recherche(), $offres);

        self::assertCount(1, $fournisseur2->prompts);
        self::assertStringNotContainsString('Entreprise 1"', $fournisseur2->prompts[0]);
        self::assertCount(2, $this->analyses()->toutes());
    }

    public function testReponseBorneeEtIdentifiantInconnuIgnore(): void
    {
        [$a, $b] = $this->offresEnregistrees(2);
        $competences = [['libelle' => str_repeat('é', 200), 'etat' => 'expert', 'couverte_par' => 'PHP']];
        for ($i = 0; $i < 25; ++$i) {
            $competences[] = ['libelle' => 'Compétence '.$i, 'etat' => 'proche', 'couverte_par' => null];
        }
        $reponse = ['offres' => [
            ReponsesConcordance::entree((int) $a->getId(), 150, $competences),
            ReponsesConcordance::entree((int) $b->getId(), -20),
            ReponsesConcordance::entree(9999, 80),
        ]];

        $this->evaluateurIa(new FournisseurFactice([$reponse]))->evaluer(new Recherche(), [$a, $b]);

        $analyses = $this->analyses();
        self::assertCount(2, $analyses->toutes(), 'l\'identifiant inconnu est ignoré');
        $analyseA = $analyses->pourOffre($a);
        self::assertSame(100, $analyseA?->getScore());
        self::assertSame(0, $analyses->pourOffre($b)?->getScore());
        self::assertCount(LecteurAnalyses::COMPETENCES_MAX, $analyseA->getCompetences());
        $premiere = $analyseA->getCompetences()[0];
        self::assertSame(LecteurAnalyses::LIBELLE_MAX, mb_strlen($premiere['libelle']));
        self::assertSame(AnalyseConcordance::ETAT_ABSENTE, $premiere['etat'], 'un état inconnu devient « absente »');
        self::assertNull($premiere['couvertePar'], 'une compétence absente n\'est couverte par rien');
    }

    public function testUneCompetenceCouverteGardeLeLibelleDuProfil(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $reponse = ['offres' => [ReponsesConcordance::entree((int) $offre->getId(), 80, [['libelle' => 'Symfony', 'etat' => 'couverte', 'couverte_par' => 'framework PHP']])]];

        $this->evaluateurIa(new FournisseurFactice([$reponse]))->evaluer(new Recherche(), [$offre]);

        $competence = $this->analyses()->pourOffre($offre)?->getCompetences()[0];
        self::assertSame(['libelle' => 'Symfony', 'etat' => 'couverte', 'couvertePar' => 'framework PHP'], $competence);
    }

    #[DataProvider('resumes')]
    public function testLeResumeEstLuBorneEtNulSIlManque(?string $recu, ?string $attendu): void
    {
        $entree = ReponsesConcordance::entree(1, 60);
        $entree['resume'] = $recu;

        $lues = (new LecteurAnalyses())->lire(['offres' => [$entree]], [1]);

        self::assertSame($attendu, $lues[1]['resume']);
        self::assertSame(60, $lues[1]['score'], 'l\'analyse reste valable');
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function resumes(): iterable
    {
        yield 'lu' => [' Vous feriez des API. ', 'Vous feriez des API.'];
        yield 'borné' => [str_repeat('é', 900), str_repeat('é', LecteurAnalyses::RESUME_MAX)];
        yield 'vide' => ['  ', null];
        yield 'absent' => [null, null];
    }

    public function testLIaRecoitLeTexteCompletSinonLaDescription(): void
    {
        $offres = $this->enregistreur()->enregistrerLot([
            new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, description: 'Accroche une', texteComplet: 'Missions détaillées '.str_repeat('x', 6000).' Profil recherché'),
            new OffreBrute('adzuna', '2', 'Développeur Symfony', 'Fictiva', remote: true, description: 'Accroche deux'),
        ], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres;
        $fournisseur = new FournisseurFactice([ReponsesConcordance::pour($offres)]);

        $this->evaluateurIa($fournisseur)->evaluer(new Recherche(), $offres);

        $prompt = $fournisseur->prompts[0];
        self::assertStringContainsString('Missions détaillées', $prompt);
        self::assertStringNotContainsString('Accroche une', $prompt);
        self::assertStringContainsString('Accroche deux', $prompt);
        self::assertStringContainsString('Profil recherché', $prompt, 'la fin d\'une longue annonce est lue aussi');
        self::assertSame(1, substr_count($prompt, '"extrait_seulement": false'));
        self::assertSame(1, substr_count($prompt, '"extrait_seulement": true'), 'sans texte complet, l\'IA sait qu\'elle n\'a qu\'un extrait');
        self::assertSame('Vous développeriez des API en PHP.', $this->analyses()->pourOffre($offres[0])?->getResume());
    }

    public function testLaFinDUneLongueAnnonceColleeEstLueParLIa(): void
    {
        $fin = ' Profil recherché';
        $texte = str_repeat('x', Offre::TEXTE_AJOUT_MAX - mb_strlen($fin)).$fin;
        $offres = $this->enregistreur()->enregistrerLot([
            new OffreBrute(Offre::SOURCE_AJOUT, '1', 'Développeur PHP', 'Acme', remote: true, texteComplet: $texte),
        ], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres;
        $fournisseur = new FournisseurFactice([ReponsesConcordance::pour($offres)]);

        $this->evaluateurIa($fournisseur)->evaluer(new Recherche(), $offres);

        self::assertStringContainsString('Profil recherché', $fournisseur->prompts[0]);
    }

    public function testRienSansFournisseur(): void
    {
        $offres = $this->offresEnregistrees(2);

        $this->evaluateurIa(null)->evaluer(new Recherche(), $offres);

        self::assertSame([], $this->analyses()->toutes());
    }

    public function testRienAvecUnProfilVide(): void
    {
        $offres = $this->offresEnregistrees(2);
        $fournisseur = new FournisseurFactice([]); // un appel ferait lever une LogicException

        $this->evaluateurIa($fournisseur, new Profil())->evaluer(new Recherche(), $offres);

        self::assertSame([], $fournisseur->prompts);
        self::assertSame([], $this->analyses()->toutes());
    }

    public function testUneErreurDeLIaNeLeveRienEtLOffreResteNonCalculee(): void
    {
        $offres = $this->offresEnregistrees(7);
        $fournisseur = new FournisseurFactice([ErreurFournisseur::nonConnecte('Claude', 'jeton expiré')]);
        $evaluateur = $this->evaluateurIa($fournisseur);

        $evaluateur->evaluer(new Recherche(), $offres);

        self::assertCount(1, $fournisseur->prompts, 'après une panne, les lots suivants ne sont pas tentés');
        self::assertSame([], $this->analyses()->toutes());
        self::assertNull($evaluateur->score(new Recherche(), $offres[0]));
    }

    public function testUneReponseInvalideNeLeveRien(): void
    {
        $offres = $this->offresEnregistrees(1);
        $fournisseur = new FournisseurFactice([['offres' => [['id' => (int) $offres[0]->getId()]]]]); // champs obligatoires manquants

        $this->evaluateurIa($fournisseur)->evaluer(new Recherche(), $offres);

        self::assertSame([], $this->analyses()->toutes());
    }

    public function testScoreLitLAnalyseEnBase(): void
    {
        $offres = $this->offresEnregistrees(2);
        $evaluateur = $this->evaluateurIa(new FournisseurFactice([ReponsesConcordance::pour([$offres[0]], 64)]));
        $evaluateur->evaluer(new Recherche(), [$offres[0]]);

        self::assertSame(64, $evaluateur->score(new Recherche(), $offres[0]));
        self::assertNull($evaluateur->score(new Recherche(), $offres[1]));
    }

    public function testRecalculerRemplaceLAnalyseExistante(): void
    {
        [$offre] = $this->offresEnregistrees(1);
        $this->evaluateurIa(new FournisseurFactice([ReponsesConcordance::pour([$offre], 40)]))->evaluer(new Recherche(), [$offre]);

        $analyse = $this->evaluateurIa(new FournisseurFactice([ReponsesConcordance::pour([$offre], 85)]))->recalculer($offre);

        self::assertSame(85, $analyse->getScore());
        self::assertSame('forte', $analyse->getNiveau());
        self::assertCount(1, $this->analyses()->toutes(), 'une seule analyse par offre');
    }

    public function testRecalculerSansFournisseurExpliqueLaCause(): void
    {
        [$offre] = $this->offresEnregistrees(1);

        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('Aucun fournisseur d\'IA');
        $this->evaluateurIa(null)->recalculer($offre);
    }
}
