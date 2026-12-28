<?php

declare(strict_types=1);

namespace App\Tests\Offre;

use App\Offre\FiltreOffres;
use PHPUnit\Framework\TestCase;

/** Pastille de l'icône filtre : nombre de filtres ajoutés par l'utilisateur. */
final class FiltreOffresTest extends TestCase
{
    public function testAucunFiltreAjouteParDefaut(): void
    {
        $filtre = new FiltreOffres();
        self::assertSame(0, $filtre->nombreActifs());

        $filtre->masquerExpirees = false;
        $filtre->recherche = 7;
        $filtre->texte = ' ';
        self::assertSame(0, $filtre->nombreActifs());
    }

    public function testChaqueFiltreAjouteCompte(): void
    {
        $filtre = new FiltreOffres();
        $filtre->texte = 'symfony';
        $filtre->source = 'adzuna';
        $filtre->contrat = 'CDI';
        $filtre->lieu = FiltreOffres::LIEU_REMOTE;
        $filtre->nouvellesSeulement = true;
        $filtre->ecartees = true;
        $filtre->masquerSousSeuil = true;

        self::assertSame(7, $filtre->nombreActifs());
    }
}
