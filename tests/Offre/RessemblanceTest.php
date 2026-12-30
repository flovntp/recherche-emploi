<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\Empreinte;
use App\Offre\Ressemblance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Deux intitulés « proches » : même poste écrit autrement ; un niveau, un lieu ou une techno en plus ou en moins ne l'est pas. */
final class RessemblanceTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function intitulesProches(): iterable
    {
        yield 'inclusif, et/&, ingénieur' => ['Développeur Backend Senior (PHP/Symfony) & IA agentique', 'Ingénieur·e Backend Senior (PHP/Symfony) et IA agentique'];
        yield 'H/F, ordre, developer' => ['Développeur PHP Symfony H/F', 'PHP Symfony Developer'];
        yield 'full stack, développeur(se), F/H' => ['Développeur(se) Full Stack PHP', 'Développeur Full-Stack PHP (F/H)'];
        yield 'back-end, engineer, développeur·euse' => ['Développeur·euse back-end PHP', 'Backend Engineer PHP'];
        yield 'lieu ajouté (le court vaut au moins 80 % du long)' => ['Développeur Backend Senior PHP Symfony', 'Développeur Backend Senior PHP Symfony - Paris'];
    }

    /** @return iterable<string, array{string, string}> */
    public static function intitulesDifferents(): iterable
    {
        yield 'lieu différent' => ['Technicien Support Applicatif Rhône', 'Technicien Support Applicatif Sud Loire'];
        yield 'techno différente' => ['Développeur PHP', 'Développeur Java'];
        yield 'niveau ajouté' => ['Développeur PHP', 'Développeur PHP senior'];
        yield 'numéro différent' => ['Développeur PHP 1', 'Développeur PHP 2'];
        yield 'niveau junior contre senior' => ['Développeur Backend Junior PHP Symfony API', 'Développeur Backend Senior PHP Symfony API'];
        yield 'lead developer' => ['Lead Developer PHP', 'Développeur PHP'];
        yield 'aucun mot de reste' => ['H/F', 'H/F'];
    }

    #[DataProvider('intitulesProches')]
    public function testDesIntitulesDuMemePosteSontProchesDansLesDeuxSens(string $a, string $b): void
    {
        self::assertTrue(Ressemblance::intitulesProches($a, $b));
        self::assertTrue(Ressemblance::intitulesProches($b, $a));
    }

    #[DataProvider('intitulesDifferents')]
    public function testDesIntitulesDePostesDifferentsNeSontPasProchesDansLesDeuxSens(string $a, string $b): void
    {
        self::assertFalse(Ressemblance::intitulesProches($a, $b));
        self::assertFalse(Ressemblance::intitulesProches($b, $a));
    }

    public function testLEntrepriseSeCompareSansFormeJuridiqueNiCasse(): void
    {
        self::assertSame(Ressemblance::entreprise('ACME'), Ressemblance::entreprise('Acme SAS'));
    }

    public function testUnePrecisionEntreParenthesesNeChangePasLEntreprise(): void
    {
        self::assertSame(Ressemblance::entreprise('Acme Conseil'), Ressemblance::entreprise('Acme Conseil (pour un client du secteur bancaire)'));
        self::assertSame(Ressemblance::entreprise('Acme'), Ressemblance::entreprise('Acme (groupe Umbrella) SAS'));
    }

    public function testUnNomEntierementEntreParenthesesEstGarde(): void
    {
        self::assertSame('acme', Ressemblance::entreprise('(Acme)'));
    }

    public function testUneEntrepriseInconnueDonneUneChaineVide(): void
    {
        self::assertSame('', Ressemblance::entreprise(null));
        self::assertSame('', Ressemblance::entreprise(''));
    }

    public function testDeuxEntreprisesDifferentesRestentDifferentes(): void
    {
        self::assertNotSame(Ressemblance::entreprise('Acme'), Ressemblance::entreprise('Umbrella SARL'));
    }

    public function testLesMotsIgnorentLaMentionHFEtLesAccents(): void
    {
        $mots = Ressemblance::mots('Développeur PHP H/F');

        self::assertContains('php', $mots);
        self::assertNotContains('h', $mots);
        self::assertNotContains('f', $mots);
    }

    /** Les empreintes déjà en base ne doivent pas changer : la formule de Empreinte::calculer() est figée. */
    public function testLEmpreinteEstFigee(): void
    {
        self::assertSame(sha1('acme|developpeur php|lyon'), Empreinte::calculer('Acme', 'Développeur PHP H/F', 'Lyon (69)', false));
    }
}
