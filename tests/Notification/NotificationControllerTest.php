<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Assistant\ConstatConfiguration;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\ChiffreurSecrets;
use App\Configuration\CoffreSecrets;
use App\Configuration\TableSecrets;
use App\Controller\NotificationController;
use App\Notification\AbonnementPushRepository;
use App\Notification\ClesVapid;
use App\Notification\CreationCles;
use App\Notification\EnvoiNotifications;
use App\Tests\Support\BaseDeDonneesTestCase;
use App\Tests\Support\Montage;
use App\Tests\Support\PasserelleFactice;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** Routes JSON des notifications, appelées directement (sans navigateur ni réseau). Clés fictives, jamais de vraie clé VAPID. */
final class NotificationControllerTest extends BaseDeDonneesTestCase
{
    public const JETON_VALIDE = 'jeton-fictif';
    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/appareil-1';

    private CoffreSecrets $coffre;

    private function suivi(): SuiviAssistant
    {
        return new SuiviAssistant($this->em, $this->createStub(ConstatConfiguration::class), new MockClock('2026-12-27 10:00:00'));
    }

    /** Coffre adossé à la base de test ; $cle : la clé maîtresse de chiffrement. */
    private function coffreEnBase(bool $avecCles, string $cle): CoffreSecrets
    {
        $coffre = new CoffreSecrets([], new TableSecrets($this->em), new MockClock('2026-12-27 10:00:00'), new ChiffreurSecrets($cle));
        if ($avecCles) {
            $coffre->enregistrer(CoffreSecrets::VAPID_PUBLIC_KEY, 'cle-publique-fictive');
            $coffre->enregistrer(CoffreSecrets::VAPID_PRIVATE_KEY, 'cle-privee-fictive');
        }

        return $coffre;
    }

    /** @param array<string, 'expire'|'echec'> $sorts */
    private function controleur(bool $avecCles = true, string $cle = Montage::CLE_FICTIVE, array $sorts = [], ?LoggerInterface $logger = null): NotificationController
    {
        $this->coffre = $this->coffreEnBase($avecCles, $cle);
        $abonnements = new AbonnementPushRepository(self::getContainer()->get('doctrine'));
        $horloge = new MockClock('2026-12-27 10:00:00');
        $jetons = new class implements CsrfTokenManagerInterface {
            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, NotificationControllerTest::JETON_VALIDE);
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return NotificationControllerTest::JETON_VALIDE === $token->getValue();
            }
        };
        $controleur = new NotificationController(
            $abonnements,
            $this->em,
            $horloge,
            new ClesVapid($this->coffre, 'mailto:test@exemple.invalid', 'http://localhost'),
            new EnvoiNotifications($abonnements, new PasserelleFactice($sorts), $this->em, $horloge, $logger ?? new NullLogger()),
            $jetons,
            new CreationCles($this->coffre, new TableSecrets($this->em), $abonnements, $this->em),
            $this->suivi(),
        );
        $conteneur = new Container();
        $conteneur->set('security.csrf.token_manager', $jetons);
        $conteneur->set('router', self::getContainer()->get('router'));
        $controleur->setContainer($conteneur);

        return $controleur;
    }

    /** @param array<string, mixed> $corps */
    private function requete(string $methode, array $corps, string $jeton = self::JETON_VALIDE): Request
    {
        $requete = Request::create('/notifications/abonnements', $methode, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($corps, \JSON_THROW_ON_ERROR));
        $requete->headers->set(NotificationController::EN_TETE_JETON, $jeton);

        return $requete;
    }

    /** @return array<string, mixed> */
    private function abonnement(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPcleFictive_p256dh-abc', 'auth' => 'authFictive_abc']];
    }

    private function nombreAbonnements(): int
    {
        $this->em->clear();

        return count((new AbonnementPushRepository(self::getContainer()->get('doctrine')))->tous());
    }

    /** @return array<string, mixed> */
    private function json(JsonResponse $reponse): array
    {
        return json_decode((string) $reponse->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    }

    public function testLaCleEtLeJetonSontDonnes(): void
    {
        $reponse = $this->controleur()->cle();

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame(['clePublique' => 'cle-publique-fictive', 'jeton' => self::JETON_VALIDE], $this->json($reponse));
    }

    public function testSansClesLeJetonEstDonneEtRienNEstCree(): void
    {
        $controleur = $this->controleur(false);

        $reponse = $controleur->cle();

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame(['clePublique' => null, 'jeton' => self::JETON_VALIDE], $this->json($reponse));
        self::assertNull($this->coffre->lire(CoffreSecrets::VAPID_PRIVATE_KEY), 'un GET ne crée jamais de clés');
    }

    public function testLAppliCreeLesClesUneSeuleFois(): void
    {
        $controleur = $this->controleur(false);

        $premiere = $controleur->creerCles($this->requete('POST', []));
        $seconde = $controleur->creerCles($this->requete('POST', []));

        self::assertSame(201, $premiere->getStatusCode());
        self::assertSame(200, $seconde->getStatusCode());
        self::assertNotEmpty($this->json($premiere)['clePublique']);
        self::assertSame($this->json($premiere), $this->json($seconde));
        self::assertNotNull($this->coffre->lire(CoffreSecrets::VAPID_PRIVATE_KEY));
    }

    public function testDesClesExistantesNeSontJamaisRemplacees(): void
    {
        $controleur = $this->controleur();
        $controleur->abonner($this->requete('POST', $this->abonnement()));

        $reponse = $controleur->creerCles($this->requete('POST', []));

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('cle-privee-fictive', $this->coffre->lire(CoffreSecrets::VAPID_PRIVATE_KEY));
        self::assertSame(1, $this->nombreAbonnements());
    }

    public function testDesClesIllisiblesSontGardees(): void
    {
        $this->controleur();
        $stocke = (new TableSecrets($this->em))->lire(CoffreSecrets::VAPID_PRIVATE_KEY);

        $reponse = $this->controleur(false, Montage::AUTRE_CLE_FICTIVE)->creerCles($this->requete('POST', []));

        self::assertSame(503, $reponse->getStatusCode());
        self::assertSame($stocke, (new TableSecrets($this->em))->lire(CoffreSecrets::VAPID_PRIVATE_KEY));
    }

    public function testSansCleDeChiffrementLaPhraseEstClaire(): void
    {
        $reponse = $this->controleur(false, '')->creerCles($this->requete('POST', []));

        self::assertSame(503, $reponse->getStatusCode());
        $message = $this->json($reponse)['erreur'];
        self::assertStringContainsString('clé de chiffrement', $message);
        self::assertStringNotContainsString('php bin/console', $message);
        self::assertStringNotContainsString('APP_CLE_SECRETS', $message);
    }

    public function testSansJetonAucuneCleNEstCreee(): void
    {
        $reponse = $this->controleur(false)->creerCles($this->requete('POST', [], 'mauvais'));

        self::assertSame(403, $reponse->getStatusCode());
        self::assertNull((new TableSecrets($this->em))->lire(CoffreSecrets::VAPID_PRIVATE_KEY));
    }

    public function testUnAbonnementFaitLEtapeInstallation(): void
    {
        $this->controleur()->abonner($this->requete('POST', $this->abonnement()));

        self::assertSame(StatutEtape::Faite, $this->suivi()->statut(EtapeAssistant::Installation));
    }

    public function testAbonneUnAppareilPuisMetsLesClesAJour(): void
    {
        $controleur = $this->controleur();

        self::assertSame(201, $controleur->abonner($this->requete('POST', $this->abonnement()))->getStatusCode());
        $renouvele = $this->abonnement();
        $renouvele['keys']['auth'] = 'nouvelleAuth_xyz';
        self::assertSame(200, $controleur->abonner($this->requete('POST', $renouvele))->getStatusCode());

        self::assertSame(1, $this->nombreAbonnements(), 'un seul abonnement par endpoint');
        $abonnement = (new AbonnementPushRepository(self::getContainer()->get('doctrine')))->tous()[0];
        self::assertSame('nouvelleAuth_xyz', $abonnement->getAuth());
    }

    public function testUnEndpointInconnuEstRefuseEnRienEnregistrer(): void
    {
        $reponse = $this->controleur()->abonner($this->requete('POST', $this->abonnement('https://exemple.invalid/push')));

        self::assertSame(422, $reponse->getStatusCode());
        self::assertSame(0, $this->nombreAbonnements());
    }

    public function testUnHoteInconnuQuiRessembleAUnServicePushEstRefuse(): void
    {
        $reponse = $this->controleur()->abonner($this->requete('POST', $this->abonnement('https://fcm.googleapis.com.exemple.invalid/fcm/send/abc')));

        self::assertSame(422, $reponse->getStatusCode());
        self::assertSame(0, $this->nombreAbonnements());
    }

    public function testDesClesManquantesOuInvalidesSontRefusees(): void
    {
        $controleur = $this->controleur();
        $sansAuth = ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'BPcleFictive']];
        $invalide = ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'a b<c>', 'auth' => 'authFictive']];

        self::assertSame(422, $controleur->abonner($this->requete('POST', $sansAuth))->getStatusCode());
        self::assertSame(422, $controleur->abonner($this->requete('POST', $invalide))->getStatusCode());
        self::assertSame(422, $controleur->abonner($this->requete('POST', ['endpoint' => 42]))->getStatusCode());
        self::assertSame(0, $this->nombreAbonnements());
    }

    public function testSansJetonValideRienNEstEnregistre(): void
    {
        $controleur = $this->controleur();

        self::assertSame(403, $controleur->abonner($this->requete('POST', $this->abonnement(), 'mauvais'))->getStatusCode());
        self::assertSame(403, $controleur->desabonner($this->requete('DELETE', ['endpoint' => self::ENDPOINT], 'mauvais'))->getStatusCode());
        self::assertSame(403, $controleur->essai($this->requete('POST', [], 'mauvais'))->getStatusCode());
        self::assertSame(0, $this->nombreAbonnements());
    }

    public function testDesabonneUnAppareilEtResteIdempotent(): void
    {
        $controleur = $this->controleur();
        $controleur->abonner($this->requete('POST', $this->abonnement()));

        self::assertSame(200, $controleur->desabonner($this->requete('DELETE', ['endpoint' => self::ENDPOINT]))->getStatusCode());
        self::assertSame(200, $controleur->desabonner($this->requete('DELETE', ['endpoint' => self::ENDPOINT]))->getStatusCode());
        self::assertSame(0, $this->nombreAbonnements());
    }

    public function testLEssaiSansAbonneDitPourquoi(): void
    {
        $reponse = $this->controleur()->essai($this->requete('POST', []));

        self::assertSame(409, $reponse->getStatusCode());
    }

    /**
     * @param list<string> $endpoints
     *
     * @return array<string, mixed>
     */
    private function essayer(NotificationController $controleur, array $endpoints): array
    {
        foreach ($endpoints as $endpoint) {
            $controleur->abonner($this->requete('POST', $this->abonnement($endpoint)));
        }

        return $this->json($controleur->essai($this->requete('POST', ['endpoint' => self::ENDPOINT])));
    }

    public function testLEssaiReussiDonneLeBilanEtLaPhrase(): void
    {
        self::assertSame([
            'envoyees' => 1,
            'supprimees' => 0,
            'echecs' => 0,
            'message' => 'Notification d\'essai envoyée à 1 appareil.',
            'appareilAbonne' => true,
        ], $this->essayer($this->controleur(), [self::ENDPOINT]));
    }

    public function testSansEndpointLAbonnementDeLAppareilEstInconnu(): void
    {
        $controleur = $this->controleur();
        $controleur->abonner($this->requete('POST', $this->abonnement()));

        self::assertNull($this->json($controleur->essai($this->requete('POST', [])))['appareilAbonne']);
    }

    public function testUnAbonnementExpireEstSupprimeEtSignale(): void
    {
        $bilan = $this->essayer($this->controleur(sorts: [self::ENDPOINT => 'expire']), [self::ENDPOINT, self::ENDPOINT.'-bis']);

        self::assertSame([1, 1, false], [$bilan['envoyees'], $bilan['supprimees'], $bilan['appareilAbonne']]);
        self::assertStringContainsString('réactivez les notifications', $bilan['message']);
        self::assertSame(1, $this->nombreAbonnements());
    }

    public function testUnEchecNEstJamaisAnnonceEnvoyeEtSeJournaliseEnErreur(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('Notification push non remise'));

        $bilan = $this->essayer($this->controleur(sorts: [self::ENDPOINT => 'echec'], logger: $logger), [self::ENDPOINT]);

        self::assertSame([0, 1, true], [$bilan['envoyees'], $bilan['echecs'], $bilan['appareilAbonne']]);
        self::assertStringContainsString('n\'a pas pu être remis', $bilan['message']);
        self::assertStringNotContainsString('envoyée', $bilan['message']);
    }
}
