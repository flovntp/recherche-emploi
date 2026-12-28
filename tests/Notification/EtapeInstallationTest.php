<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Controller\NotificationController;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Étape 5 du guidage : installation et notifications, puis « fait » après un abonnement (routes réelles, sans réseau). */
final class EtapeInstallationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    public function testLEcranGuideSansCommandeNiNomDeVariable(): void
    {
        $page = $this->client->request('GET', '/assistant/etape/5');

        self::assertResponseIsSuccessful();
        $html = $page->filter('body')->html();
        self::assertStringContainsString('Sur l\'écran d\'accueil', $page->filter('body')->text());
        self::assertCount(1, $page->filter('[data-controller="notifications-push"]'));
        foreach (['php bin/console', 'VAPID', 'APP_', 'Bientôt disponible'] as $interdit) {
            self::assertStringNotContainsString($interdit, $html);
        }
        self::assertStringNotContainsString('Un appareil est abonné', $html);
    }

    public function testLEtapeEstFaiteApresUnAbonnement(): void
    {
        $this->client->request('GET', '/notifications/cle');
        $jeton = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR)['jeton'];
        $abonnement = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/appareil-1', 'keys' => ['p256dh' => 'BPcleFictive', 'auth' => 'authFictive']];

        $this->client->request('POST', '/notifications/abonnements', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_'.str_replace('-', '_', strtoupper(NotificationController::EN_TETE_JETON)) => $jeton,
        ], json_encode($abonnement, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        $page = $this->client->request('GET', '/assistant/etape/5');
        self::assertStringContainsString('Un appareil est abonné', $page->filter('body')->text());
    }
}
