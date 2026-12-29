<?php

declare(strict_types=1);

namespace App\Tests\Recherche;

use App\Evenement\ActualisationEvenements;
use App\Offre\ChercheLesOffres;
use App\Offre\OffreSource;
use App\Offre\RegistreSources;
use App\Offre\ResultatSource;
use App\Offre\SourceOffres;
use App\Recherche\CritereRecherche;
use App\Recherche\LanceurVeille;
use App\Recherche\Recherche;
use App\Reglages\StockReglages;
use App\Tests\Support\BaseDeDonneesTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class LanceurVeilleTest extends BaseDeDonneesTestCase
{
    private const INTITULE_EN_PANNE = 'Intitulé en panne';
    private const MESSAGE_TECHNIQUE = 'SQLSTATE secret';

    private function recherche(string $titre, string $intitule): void
    {
        $recherche = new Recherche();
        $recherche->setTitre($titre);
        $recherche->setIntitules([$intitule]);
        $recherche->setRemote(true);
        $recherche->setActive(true);
        $this->em->persist($recherche);
        $this->em->flush();
    }

    /** Trois recherches actives, la deuxième fait échouer la base. */
    private function troisRecherches(): void
    {
        $this->recherche('Première', 'Développeur PHP');
        $this->recherche('Deuxième', self::INTITULE_EN_PANNE);
        $this->recherche('Troisième', 'Consultant Symfony');
    }

    /** Le lanceur du conteneur, avec une source factice et des événements qui réussissent ou échouent. */
    private function lanceur(?\Throwable $erreurEvenements = null): LanceurVeille
    {
        $conteneur = self::getContainer();
        $conteneur->set(RegistreSources::class, new RegistreSources([new SourceQuiFermeLaBase(self::getContainer()->get('doctrine'))]));
        $conteneur->set(ActualisationEvenements::class, new EvenementsFactices($erreurEvenements));

        return $conteneur->get(LanceurVeille::class);
    }

    /** Le gestionnaire de la base, rouvert s'il a été fermé par l'erreur simulée. */
    private function baseOuverte(): EntityManagerInterface
    {
        $registre = self::getContainer()->get('doctrine');
        $em = $registre->getManager();
        if (!$em->isOpen()) {
            $em = $registre->resetManager();
        }
        $em->clear();

        return $em;
    }

    /** @return list<string> les intitulés des offres enregistrées */
    private function intitulesEnregistres(): array
    {
        $intitules = array_map(static fn ($o): string => $o->getIntitule(), $this->baseOuverte()->getRepository(\App\Offre\Offre::class)->findAll());
        sort($intitules);

        return $intitules;
    }

    private function derniereErreur(string $titre): ?string
    {
        return $this->baseOuverte()->getRepository(Recherche::class)->findOneBy(['titre' => $titre])?->getDerniereErreur();
    }

    public function testUneRechercheEnEchecNArretePasLesAutres(): void
    {
        $this->troisRecherches();

        $bilan = $this->lanceur()->lancer();

        self::assertSame(['Consultant Symfony', 'Développeur PHP'], $this->intitulesEnregistres());
        self::assertSame(2, $bilan['nouvelles']);
        self::assertSame(3, $bilan['recherches']);
    }

    public function testLeBilanDonneUnMessageSansDetailTechnique(): void
    {
        $this->troisRecherches();

        $bilan = $this->lanceur()->lancer();

        self::assertSame(['La recherche « Deuxième » a échoué ; les autres ont continué.'], $bilan['erreurs']);
        self::assertStringNotContainsString('SQLSTATE', (string) json_encode($bilan, JSON_UNESCAPED_UNICODE));
    }

    public function testLaRechercheEnEchecPorteLeMessageEtLesAutresNonPas(): void
    {
        $this->troisRecherches();

        $this->lanceur()->lancer();

        self::assertSame('La recherche « Deuxième » a échoué ; les autres ont continué.', $this->derniereErreur('Deuxième'));
        self::assertStringNotContainsString('SQLSTATE', (string) $this->derniereErreur('Deuxième'));
        self::assertNull($this->derniereErreur('Première'));
        self::assertNull($this->derniereErreur('Troisième'));
    }

    public function testLaDerniereVeilleEstNoteMalgreLEchec(): void
    {
        $this->troisRecherches();

        $this->lanceur()->lancer();

        self::assertNotNull((new StockReglages($this->baseOuverte()))->charger()->getDerniereVeille());
    }

    public function testAucuneOffreNEstMarqueeAbsenteQuandUneRechercheEchoue(): void
    {
        $this->enregistreur()->enregistrer([self::brute(source: 'adzuna', id: 'ancienne', intitule: 'Ancienne annonce')], new \DateTimeImmutable('2026-12-20 08:00:00'));
        $this->troisRecherches();

        $bilan = $this->lanceur()->lancer();

        self::assertSame(0, $bilan['expirees']);
        foreach ($this->baseOuverte()->getRepository(OffreSource::class)->findAll() as $lien) {
            self::assertSame(0, $lien->getAbsences(), $lien->getIdExterne());
        }
    }

    public function testLEchecDesEvenementsNEmpechePasDeNoterLaDerniereVeille(): void
    {
        $this->recherche('Première', 'Développeur PHP');

        $bilan = $this->lanceur(new \RuntimeException(self::MESSAGE_TECHNIQUE))->lancer();

        self::assertNotNull((new StockReglages($this->baseOuverte()))->charger()->getDerniereVeille());
        self::assertSame(1, $bilan['nouvelles']);
        self::assertStringNotContainsString('SQLSTATE', (string) json_encode($bilan, JSON_UNESCAPED_UNICODE));
    }
}

/** Source de test : une offre par intitulé ; l'intitulé « en panne » ferme le gestionnaire de base puis lève une erreur technique. */
final class SourceQuiFermeLaBase implements SourceOffres
{
    use ChercheLesOffres;

    public function __construct(private readonly object $doctrine)
    {
    }

    public function identifiant(): string
    {
        return 'adzuna';
    }

    public function nom(): string
    {
        return 'Source fictive';
    }

    public function estConfiguree(): bool
    {
        return true;
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return true;
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        if ('Intitulé en panne' === $critere->intitule) {
            $this->doctrine->getManager()->close();

            throw new \RuntimeException('SQLSTATE secret');
        }

        return new ResultatSource([BaseDeDonneesTestCase::brute('adzuna', md5($critere->intitule), $critere->intitule, 'Entreprise Exemple')]);
    }
}

/** Événements factices : aucun appel réseau, un échec technique si demandé. */
final class EvenementsFactices extends ActualisationEvenements
{
    public function __construct(private readonly ?\Throwable $erreur = null)
    {
    }

    public function actualiser(): array
    {
        if (null !== $this->erreur) {
            throw $this->erreur;
        }

        return ['crees' => 0, 'erreurs' => []];
    }
}
