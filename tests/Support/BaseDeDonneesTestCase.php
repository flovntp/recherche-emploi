<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Evenement\EvenementRepository;
use App\Offre\EnregistreurOffres;
use App\Offre\OffreBrute;
use App\Offre\OffreRepository;
use App\Recherche\RechercheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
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
