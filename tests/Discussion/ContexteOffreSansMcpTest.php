<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Tests\Support\FournisseurFactice;

/** Un fournisseur sans MCP n'a pas de session à reprendre : il reçoit le bloc <contexte_offre> à chaque tour. */
final class ContexteOffreSansMcpTest extends BaseContexteOffreTestCase
{
    protected function creerFournisseur(): FournisseurFactice
    {
        return new FournisseurFactice();
    }

    public function testLeBlocEstDansLePromptDeChaqueTourSansJamaisEtreEnregistre(): void
    {
        $avant = count($this->ia->prompts);
        $this->reponsesIa([['reponse' => 'Premier avis.'], ['reponse' => 'Second avis.']]);
        $this->poserContexte();

        $this->ecrire('Que penses-tu de ma lettre ?');
        $this->ecrire('Et pour le CV ?');

        self::assertCount($avant + 2, $this->ia->prompts);
        foreach ([$avant, $avant + 1] as $tour) {
            self::assertStringContainsString(self::OUVERTURE, $this->ia->prompts[$tour]);
            self::assertStringContainsString('Ma lettre fictive pour Acme.', $this->ia->prompts[$tour]);
        }
        $enBase = implode("\n", $this->em()->getConnection()->fetchFirstColumn('SELECT texte FROM discussion_message'));
        self::assertStringNotContainsString('contexte_offre', $enBase);
    }

    public function testSansContexteLePromptNeContientPasLeBloc(): void
    {
        $avant = count($this->ia->prompts);
        $this->reponsesIa([['reponse' => 'Bonjour.']]);

        $this->ecrire('Bonjour');

        self::assertStringNotContainsString(self::OUVERTURE, $this->ia->prompts[$avant]);
    }
}
