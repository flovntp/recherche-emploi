<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Candidature\RapprochementSuivi;
use App\Candidature\StatutCandidature;
use App\Notification\AbonnementPush;
use App\Notification\AbonnementPushRepository;
use App\Notification\EnvoiNotifications;
use App\Notification\NotifierNouvellesOffres;
use App\Offre\Concordance\EvaluateurConcordance;
use App\Offre\Concordance\EvaluateurConcordanceNul;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Recherche\FiltresRecherche;
use App\Recherche\NouvellesOffresTrouvees;
use App\Recherche\Recherche;
use App\Recherche\RechercheOffre;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\ConvertisseurFixe;
use App\Tests\Support\FournisseurFactice;
use App\Tests\Support\PasserelleFactice;
use App\Tests\Support\ReponsesConcordance;
use App\Tests\Support\SuiviFactice;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** Notification groupée : une par recherche et par passage. Passerelle simulée, données fictives, aucun réseau. */
final class NotifierNouvellesOffresTest extends BaseDeDonneesTestCase
{
    private const MAINTENANT = '2026-12-27 10:00:00';

    private function abonner(string $endpoint = 'https://fcm.googleapis.com/fcm/send/appareil-1'): AbonnementPush
    {
        $abonnement = new AbonnementPush($endpoint, 'cle-p256dh-fictive', 'cle-auth-fictive', new \DateTimeImmutable(self::MAINTENANT));
        $this->em->persist($abonnement);
        $this->em->flush();

        return $abonnement;
    }

    private function recherche(string $intitule = 'Développeur PHP'): Recherche
    {
        $recherche = new Recherche();
        $recherche->setIntitules([$intitule]);
        $this->em->persist($recherche);
        $this->em->flush();

        return $recherche;
    }

    /**
     * Enregistre des offres, crée leurs liens avec la recherche et rend l'événement du passage.
     *
     * @param list<OffreBrute> $brutes
     */
    private function passage(Recherche $recherche, array $brutes, ?EvaluateurConcordance $concordance = null): NouvellesOffresTrouvees
    {
        $lot = $this->enregistreur()->enregistrerLot($brutes, new \DateTimeImmutable(self::MAINTENANT));
        $nouvelles = $this->suiviNouveautes($concordance)->nouvellesPour($recherche, $lot->offres, new \DateTimeImmutable(self::MAINTENANT));
        $this->em->flush();

        return new NouvellesOffresTrouvees(count($nouvelles), $recherche, $nouvelles);
    }

    private function ecouteur(PasserelleFactice $passerelle, ?EvaluateurConcordance $concordance = null): NotifierNouvellesOffres
    {
        $horloge = new MockClock(self::MAINTENANT);
        $routes = new RouteCollection();
        $routes->add('offres', new Route('/offres'));
        $routes->add('offre', new Route('/offres/{id}'));
        $abonnements = new AbonnementPushRepository(self::getContainer()->get('doctrine'));

        return new NotifierNouvellesOffres(
            new FiltresRecherche(new ConvertisseurFixe()),
            $concordance ?? new EvaluateurConcordanceNul(),
            self::getContainer()->get(RapprochementSuivi::class),
            new EnvoiNotifications($abonnements, $passerelle, $this->em, $horloge, new NullLogger()),
            $this->liensRechercheOffre(),
            new UrlGenerator($routes, new RequestContext()),
            $horloge,
            new NullLogger(),
        );
    }

    private function offreBrute(string $id, ?int $salaireMin = null, ?int $salaireMax = null): OffreBrute
    {
        return new OffreBrute(source: 'adzuna', idExterne: $id, intitule: 'Développeur PHP '.$id, entreprise: 'Entreprise '.$id, remote: true, salaireMin: $salaireMin, salaireMax: $salaireMax);
    }

    public function testUneSeuleNotificationAuPluriel(): void
    {
        $this->abonner();
        $recherche = $this->recherche('Développeur PHP');
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle))($this->passage($recherche, [$this->offreBrute('1'), $this->offreBrute('2'), $this->offreBrute('3')]));

        self::assertCount(1, $passerelle->messages, 'une seule notification pour tout le passage');
        $message = $passerelle->messages[0];
        self::assertSame('3 nouvelles offres de Développeur PHP', $message->titre);
        self::assertSame('/offres?recherche='.$recherche->getId(), $message->url);
        self::assertSame('recherche-'.$recherche->getId(), $message->tag);
        self::assertStringContainsString('Développeur PHP 1 — Entreprise 1', $message->corps);
    }

    public function testTexteAuSingulier(): void
    {
        $this->abonner();
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle))($this->passage($this->recherche('Consultant Symfony'), [$this->offreBrute('1')]));

        self::assertSame('1 nouvelle offre de Consultant Symfony', $passerelle->messages[0]->titre);
    }

    public function testUneSeuleOffreSOuvreDirectement(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $passerelle = new PasserelleFactice();
        $evenement = $this->passage($recherche, [$this->offreBrute('1')]);

        ($this->ecouteur($passerelle))($evenement);

        self::assertSame('/offres/'.$evenement->offres[0]->getId().'?recherche='.$recherche->getId(), $passerelle->messages[0]->url);
    }

    public function testUneSeuleOffreRetenueParLesFiltresSOuvreDirectement(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setSalaireMin(60000);
        $recherche->setInclureSansSalaire(false);
        $passerelle = new PasserelleFactice();
        $evenement = $this->passage($recherche, [$this->offreBrute('1', 30000, 40000), $this->offreBrute('2', 65000, 70000)]);
        $retenue = null;
        foreach ($evenement->offres as $offre) {
            if ('Développeur PHP 2' === $offre->getIntitule()) {
                $retenue = $offre;
            }
        }

        ($this->ecouteur($passerelle))($evenement);

        self::assertNotNull($retenue);
        self::assertSame('1 nouvelle offre de Développeur PHP', $passerelle->messages[0]->titre);
        self::assertSame('/offres/'.$retenue->getId().'?recherche='.$recherche->getId(), $passerelle->messages[0]->url);
    }

    public function testRienSiLaRechercheNeNotifiePas(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setNotifier(false);
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle))($this->passage($recherche, [$this->offreBrute('1')]));

        self::assertSame([], $passerelle->messages);
    }

    public function testRienSiAucuneOffreNePasseLesFiltres(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setSalaireMin(60000);
        $recherche->setSalaireMax(80000);
        $recherche->setInclureSansSalaire(false);
        $passerelle = new PasserelleFactice();

        // Une offre sans salaire (refusée) et une offre trop bien payée ou trop peu : aucune ne passe.
        ($this->ecouteur($passerelle))($this->passage($recherche, [$this->offreBrute('1'), $this->offreBrute('2', 30000, 40000)]));

        self::assertSame([], $passerelle->messages);
    }

    public function testSeulesLesOffresQuiPassentLesFiltresSontComptees(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setSalaireMin(60000);
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle))($this->passage($recherche, [$this->offreBrute('1', 65000, 70000), $this->offreBrute('2', 30000, 40000), $this->offreBrute('3', 62000, null)]));

        self::assertSame('2 nouvelles offres de Développeur PHP', $passerelle->messages[0]->titre);
    }

    public function testUneOffreSousLeSeuilDeConcordanceNEstPasNotifiee(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setSeuilConcordance(60);
        $recherche->setMasquerSousSeuil(true);
        $passerelle = new PasserelleFactice();
        $concordance = new class implements EvaluateurConcordance {
            public function evaluer(Recherche $recherche, array $offres): void
            {
            }

            public function score(Recherche $recherche, Offre $offre): ?int
            {
                return match ($offre->getIntitule()) {
                    'Développeur PHP 1' => 20,
                    'Développeur PHP 2' => 90,
                    default => null, // non calculé : jamais écartée
                };
            }
        };

        ($this->ecouteur($passerelle, $concordance))($this->passage($recherche, [$this->offreBrute('1'), $this->offreBrute('2'), $this->offreBrute('3')]));

        self::assertSame('2 nouvelles offres de Développeur PHP', $passerelle->messages[0]->titre);
    }

    /** De bout en bout : l'IA note deux offres sur trois, seuil 60 avec masquage : la notée 40 est écartée, la non calculée reste. */
    public function testDeBoutEnBoutLaConcordanceFiltreLaNotification(): void
    {
        $this->abonner();
        $recherche = $this->recherche('Développeur PHP');
        $recherche->setSeuilConcordance(60);
        $recherche->setMasquerSousSeuil(true);
        $offres = $this->enregistreur()->enregistrerLot([$this->offreBrute('1'), $this->offreBrute('2'), $this->offreBrute('3')], new \DateTimeImmutable(self::MAINTENANT))->offres;
        $scores = ['Développeur PHP 1' => 80, 'Développeur PHP 2' => 40]; // la troisième n'est pas notée par l'IA
        $entrees = [];
        foreach ($offres as $offre) {
            if (isset($scores[$offre->getIntitule()])) {
                $entrees[] = ReponsesConcordance::entree((int) $offre->getId(), $scores[$offre->getIntitule()]);
            }
        }
        $fournisseur = new FournisseurFactice([['offres' => $entrees]]);
        $evaluateur = $this->evaluateurIa($fournisseur);
        $nouvelles = $this->suiviNouveautes($evaluateur)->nouvellesPour($recherche, $offres, new \DateTimeImmutable(self::MAINTENANT));
        $this->em->flush();
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle, $evaluateur))(new NouvellesOffresTrouvees(count($nouvelles), $recherche, $nouvelles));

        self::assertCount(1, $fournisseur->prompts, 'un seul appel pour les trois offres');
        self::assertCount(1, $passerelle->messages, 'une seule notification');
        $message = $passerelle->messages[0];
        self::assertSame('2 nouvelles offres de Développeur PHP', $message->titre);
        self::assertSame('/offres?recherche='.$recherche->getId(), $message->url);
        self::assertStringContainsString('Développeur PHP 1', $message->corps);
        self::assertStringContainsString('Développeur PHP 3', $message->corps);
        self::assertStringNotContainsString('Développeur PHP 2', $message->corps);
    }

    public function testLesLiensDesOffresNotifieesSontMarques(): void
    {
        $this->abonner();
        $recherche = $this->recherche();
        $recherche->setSalaireMin(60000);
        $recherche->setInclureSansSalaire(false);
        $evenement = $this->passage($recherche, [$this->offreBrute('1', 65000, 70000), $this->offreBrute('2')]);

        ($this->ecouteur(new PasserelleFactice()))($evenement);

        $this->em->clear();
        $notifiees = array_map(
            static fn (RechercheOffre $l): bool => null !== $l->getNotifieeLe(),
            $this->em->getRepository(RechercheOffre::class)->findAll(),
        );
        sort($notifiees);
        self::assertSame([false, true], $notifiees, 'l\'offre filtrée n\'est pas marquée notifiée');
    }

    public function testSansAbonneRienNEstMarqueNotifie(): void
    {
        $evenement = $this->passage($this->recherche(), [$this->offreBrute('1')]);

        ($this->ecouteur(new PasserelleFactice()))($evenement);

        $this->em->clear();
        foreach ($this->em->getRepository(RechercheOffre::class)->findAll() as $lien) {
            self::assertNull($lien->getNotifieeLe());
        }
    }

    private function suivreOffre1(StatutCandidature $statut = StatutCandidature::Envoyee, bool $liee = false): void
    {
        $offre = $liee ? $this->em->getRepository(Offre::class)->findOneBy(['intitule' => 'Développeur PHP 1']) : null;
        SuiviFactice::candidature($this->em, 'Entreprise 1', 'Développeur PHP 1', $statut, $offre, SuiviFactice::ENVOI);
    }

    public function testUneSeuleOffreSemblableAuSuiviNeNotifiePas(): void
    {
        $this->abonner();
        $this->suivreOffre1();
        $passerelle = new PasserelleFactice();

        ($this->ecouteur($passerelle))($this->passage($this->recherche(), [$this->offreBrute('1')]));

        self::assertSame([], $passerelle->messages);
    }

    public function testUneOffreSemblableEtUneNeuveDonnentUneNotificationQuiNeCiteQueLaNeuve(): void
    {
        $this->abonner();
        $this->suivreOffre1();
        $recherche = $this->recherche();
        $passerelle = new PasserelleFactice();
        $evenement = $this->passage($recherche, [$this->offreBrute('1'), $this->offreBrute('2')]);
        $neuve = array_values(array_filter($evenement->offres, static fn (Offre $o): bool => 'Développeur PHP 2' === $o->getIntitule()))[0];

        ($this->ecouteur($passerelle))($evenement);

        self::assertCount(1, $passerelle->messages);
        $message = $passerelle->messages[0];
        self::assertSame('1 nouvelle offre de Développeur PHP', $message->titre);
        self::assertSame('/offres/'.$neuve->getId().'?recherche='.$recherche->getId(), $message->url);
        self::assertStringContainsString('Développeur PHP 2 — Entreprise 2', $message->corps);
        self::assertStringNotContainsString('Entreprise 1', $message->corps);
    }

    public function testUneOffreDejaAuSuiviNeNotifiePas(): void
    {
        $this->abonner();
        $passerelle = new PasserelleFactice();
        $evenement = $this->passage($this->recherche(), [$this->offreBrute('1')]);
        $this->suivreOffre1(StatutCandidature::AEnvoyer, liee: true);

        ($this->ecouteur($passerelle))($evenement);

        self::assertSame([], $passerelle->messages);
    }

    public function testUneOffreSemblableNEstPasMarqueeNotifiee(): void
    {
        $this->abonner();
        $this->suivreOffre1();
        $evenement = $this->passage($this->recherche(), [$this->offreBrute('1'), $this->offreBrute('2')]);

        ($this->ecouteur(new PasserelleFactice()))($evenement);

        $this->em->clear();
        $notifiees = [];
        foreach ($this->em->getRepository(RechercheOffre::class)->findAll() as $lien) {
            $notifiees[$lien->getOffre()->getIntitule()] = null !== $lien->getNotifieeLe();
        }
        self::assertSame(['Développeur PHP 1' => false, 'Développeur PHP 2' => true], $notifiees);
    }

    public function testUnAbonnementRepondu410EstSupprime(): void
    {
        $this->abonner('https://fcm.googleapis.com/fcm/send/mort');
        $this->abonner('https://web.push.apple.com/vivant');
        $passerelle = new PasserelleFactice(['https://fcm.googleapis.com/fcm/send/mort' => 'expire']);

        ($this->ecouteur($passerelle))($this->passage($this->recherche(), [$this->offreBrute('1')]));

        $this->em->clear();
        $restants = (new AbonnementPushRepository(self::getContainer()->get('doctrine')))->tous();
        self::assertCount(1, $restants);
        self::assertSame('https://web.push.apple.com/vivant', $restants[0]->getEndpoint());
        self::assertNotNull($restants[0]->getDernierSucces());
    }

    public function testUnEchecDEnvoiNeSupprimePasEtNeLeveRien(): void
    {
        $this->abonner('https://fcm.googleapis.com/fcm/send/en-panne');
        $passerelle = new PasserelleFactice(['https://fcm.googleapis.com/fcm/send/en-panne' => 'echec']);

        ($this->ecouteur($passerelle))($this->passage($this->recherche(), [$this->offreBrute('1')]));

        $this->em->clear();
        self::assertCount(1, (new AbonnementPushRepository(self::getContainer()->get('doctrine')))->tous());
    }
}
