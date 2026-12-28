<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Devise\TauxDeChange;
use App\Offre\EnregistreurOffres;
use App\Offre\OffreBrute;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/** Page /offres : un salaire en devise étrangère n'est affiché qu'en euros. Taux et offres fictifs. */
final class SalaireAfficheTest extends WebTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vntp-devise-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
        $_ENV['DATA_DIR'] = $_SERVER['DATA_DIR'] = $this->dossier;
    }

    protected function tearDown(): void
    {
        static::getContainer()->get('cache.app')->clear(); // les taux fictifs ne doivent pas servir à un autre test
        unset($_ENV['DATA_DIR'], $_SERVER['DATA_DIR']);
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    public function testLeSalaireNEstAfficheQuEnEuros(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        // Taux fictif déjà en cache : la BCE n'est pas appelée.
        $cache = static::getContainer()->get('cache.app');
        $cache->save($cache->getItem(TauxDeChange::CLE_FRAIS)->set(['CAD' => 1.6]));
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine')->getManager();
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        [$annuel, $horaire, $euros, $libre, $sansTaux] = static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([
            new OffreBrute('jobicy', '1', 'Développeur PHP', 'Acme', remote: true, salaireTexte: '75 000 – 95 000 CAD/an', salaireMin: 75000, salaireMax: 95000, salaireDevise: 'CAD'),
            new OffreBrute('jobicy', '2', 'Développeur Symfony', 'Fictiva', remote: true, salaireTexte: '35 CAD/heure (≈ 63 700 CAD/an)', salaireMin: 63700, salaireMax: 63700, salaireDevise: 'CAD'),
            new OffreBrute('jobicy', '3', 'Développeur Web', 'Exemplia', remote: true, salaireTexte: '50 000 EUR/an', salaireMin: 50000, salaireDevise: 'EUR'),
            new OffreBrute('remotive', '4', 'Développeur Go', 'Factice', remote: true, salaireTexte: 'CA$80k - CA$96k'),
            new OffreBrute('remotive', '5', 'Développeur Rust', 'Modelo', remote: true, salaireTexte: '£50k'),
        ], new \DateTimeImmutable())->offres;

        // « Plus tard » : sans configuration, /offres renvoie vers le guidage.
        $jeton = $client->request('GET', '/assistant/etape/1')->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/assistant/plus-tard', ['_token' => $jeton]);
        $page = $client->request('GET', '/offres');

        self::assertResponseIsSuccessful();
        $ligne = static fn (?int $id): string => str_replace("\u{A0}", ' ', $page->filter('#offre-'.$id.' .infos-offre p.petit')->text(normalizeWhitespace: false));
        self::assertStringContainsString('≈ 47 – 59 k€/an', $ligne($annuel->getId()));
        self::assertStringContainsString('≈ 22 €/h (≈ 40 k€/an)', $ligne($horaire->getId()));
        self::assertStringContainsString('≈ 50 – 60 k€/an', $ligne($libre->getId()));
        self::assertStringNotContainsString('CA', $ligne($annuel->getId()).$ligne($horaire->getId()).$ligne($libre->getId()));
        self::assertStringContainsString('50 k€/an', $ligne($euros->getId()));
        self::assertStringNotContainsString('≈', $ligne($euros->getId()));
        self::assertStringContainsString('£50k', $ligne($sansTaux->getId()), "sans taux, le texte d'origine reste");
    }
}
