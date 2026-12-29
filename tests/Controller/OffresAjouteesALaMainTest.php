<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\OffreSource;
use App\Tests\Support\NavigateurTestCase;

/** La liste /offres montre les offres de la veille, pas celles que l'utilisateur a seulement ajoutées à la main. */
final class OffresAjouteesALaMainTest extends NavigateurTestCase
{
    private const LIEN = 'https://www.linkedin.com/jobs/view/1234567890';

    private function ajoutee(string $id = 'a1'): Offre
    {
        $brute = new OffreBrute(Offre::SOURCE_AJOUT, $id, 'Poste ajouté', 'Globex', remote: true, url: self::LIEN, texteComplet: 'Texte collé fictif.');

        return static::getContainer()->get(EnregistreurOffres::class)->enregistrerLot([$brute], new \DateTimeImmutable('2026-12-27 09:00:00'))->offres[0];
    }

    private function visible(Offre $offre): bool
    {
        return 1 === $this->client->request('GET', '/offres')->filter('#offre-'.$offre->getId())->count();
    }

    public function testUneOffreDeLaVeilleEstAffichee(): void
    {
        self::assertTrue($this->visible($this->offre('Poste de la veille')));
    }

    public function testUneOffreSeulementAjouteeALaMainEstMasquee(): void
    {
        $offre = $this->ajoutee();
        $id = $offre->getId();
        $this->offre('Poste de la veille', 'Acme', '2');

        $page = $this->client->request('GET', '/offres');

        self::assertCount(0, $page->filter('#offre-'.$id));
        self::assertCount(1, $page->filter('article.offre'), 'seule l\'offre de la veille reste');
    }

    public function testUneOffreALaFoisDeLaVeilleEtAjouteeEstAffichee(): void
    {
        $offre = $this->offre('Poste mixte', 'Initech', '3');
        $offre->ajouterLien(new OffreSource($offre, Offre::SOURCE_AJOUT, 'a3', self::LIEN, new \DateTimeImmutable('2026-12-27')));
        $this->em()->flush();

        self::assertTrue($this->visible($offre));
    }

    public function testUneOffreSansAucunLienResteAffichee(): void
    {
        $offre = new Offre('empreinte-sans-lien', 'Poste sans lien', new \DateTimeImmutable('2026-12-27 09:00:00'));
        $this->em()->persist($offre);
        $this->em()->flush();

        self::assertTrue($this->visible($offre));
    }
}
