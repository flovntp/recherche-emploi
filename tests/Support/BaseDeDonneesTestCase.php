<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Evenement\EvenementRepository;
use App\Ia\FournisseurIa;
use App\Ia\RegistreFournisseurs;
use App\Ia\ReglagesIa;
use App\Offre\Concordance\AnalyseConcordanceRepository;
use App\Offre\Concordance\EvaluateurConcordance;
use App\Offre\Concordance\EvaluateurConcordanceIa;
use App\Offre\Concordance\EvaluateurConcordanceNul;
use App\Offre\Concordance\LecteurAnalyses;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\OffreRepository;
use App\Profil\Profil;
use App\Profil\ProfilExporteur;
use Symfony\Component\Clock\MockClock;
use App\Recherche\RechercheOffreRepository;
use App\Recherche\RechercheRepository;
use App\Recherche\SuiviNouveautes;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Base des tests qui touchent la base : SQLite en mémoire, schéma créé à chaque test. */
abstract class BaseDeDonneesTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $registre = self::getContainer()->get('doctrine');
        $this->em = $registre->getManager();
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    protected function offres(): OffreRepository
    {
        return new OffreRepository(self::getContainer()->get('doctrine'));
    }

    protected function recherches(): RechercheRepository
    {
        return new RechercheRepository(self::getContainer()->get('doctrine'));
    }

    protected function liensRechercheOffre(): RechercheOffreRepository
    {
        return new RechercheOffreRepository(self::getContainer()->get('doctrine'));
    }

    /** Le suivi des nouveautés par recherche, avec la concordance nulle par défaut (ou celle donnée). */
    protected function suiviNouveautes(?EvaluateurConcordance $concordance = null): SuiviNouveautes
    {
        return new SuiviNouveautes($this->em, $this->liensRechercheOffre(), $concordance ?? new EvaluateurConcordanceNul(), new NullLogger());
    }

    protected function analyses(): AnalyseConcordanceRepository
    {
        return new AnalyseConcordanceRepository(self::getContainer()->get('doctrine'));
    }

    /** Un profil assez renseigné pour n'être pas vide. */
    protected function profilRenseigne(): Profil
    {
        $profil = new Profil();
        $profil->setNomComplet('Camille Fictive');
        $profil->setCompetences(['PHP', 'framework PHP']);

        return $profil;
    }

    /** L'évaluateur par l'IA avec ce fournisseur (aucun fournisseur choisi si nul), sans réseau. */
    protected function evaluateurIa(?FournisseurIa $fournisseur, ?Profil $profil = null): EvaluateurConcordanceIa
    {
        $registre = null === $fournisseur ? new RegistreFournisseurs([], new ReglagesIa(Montage::stockReglages())) : Montage::registre($fournisseur);

        return new EvaluateurConcordanceIa(
            $registre,
            Montage::stockProfil($profil ?? $this->profilRenseigne()),
            new ProfilExporteur(),
            $this->analyses(),
            new LecteurAnalyses(),
            $this->em,
            new MockClock('2026-12-27 10:00:00'),
            new NullLogger(),
        );
    }

    /**
     * Enregistre $nombre offres distinctes et les rend (identifiants attribués).
     *
     * @return list<Offre>
     */
    protected function offresEnregistrees(int $nombre): array
    {
        $brutes = array_map(static fn (int $i): OffreBrute => self::brute(id: (string) $i, intitule: 'Développeur PHP '.$i, entreprise: 'Entreprise '.$i), range(1, $nombre));

        return $this->enregistreur()->enregistrerLot($brutes, new \DateTimeImmutable('2026-12-27 09:00:00'))->offres;
    }

    protected function evenements(): EvenementRepository
    {
        return new EvenementRepository(self::getContainer()->get('doctrine'));
    }

    protected function enregistreur(): EnregistreurOffres
    {
        return new EnregistreurOffres($this->em, $this->offres());
    }

    public static function brute(string $source = 'adzuna', string $id = '1', string $intitule = 'Développeur PHP', string $entreprise = 'Acme', ?string $lieu = null, bool $remote = true, ?\DateTimeImmutable $expireLe = null): OffreBrute
    {
        return new OffreBrute(source: $source, idExterne: $id, intitule: $intitule, entreprise: $entreprise, lieu: $lieu, remote: $remote, url: 'https://exemple.test/'.$source.'/'.$id, expireLe: $expireLe);
    }
}
