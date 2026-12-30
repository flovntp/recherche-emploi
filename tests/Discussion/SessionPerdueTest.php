<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Ia\SortieCommande;
use App\Tests\Support\LanceurFactice;

/** Une session de Claude perdue (« No conversation found… ») : un second essai sans --resume, avec les échanges de la conversation ; toute autre erreur reste une erreur. */
final class SessionPerdueTest extends BaseDiscussionTestCase
{
    private const SESSION_PERDUE = 'session-fictive-perdue';

    /** @param list<SortieCommande> $echecs sorties servies à la place d'une réponse, dans l'ordre, à partir du deuxième appel */
    private function monterAvecEchecs(array $echecs): void
    {
        $this->lanceur = new LanceurFactice(function () use (&$echecs): SortieCommande {
            // L'appel en cours est déjà enregistré : le premier message passe, les suivants échouent tant qu'il reste des échecs.
            if (count($this->lanceur->appels) >= 2 && [] !== $echecs) {
                return array_shift($echecs);
            }

            return $this->enveloppe('Voici ma réponse.');
        });
        $this->assembler($this->claude($this->lanceur));
    }

    private function sessionPerdue(): SortieCommande
    {
        return new SortieCommande(1, '', 'No conversation found with session ID: '.self::SESSION_PERDUE);
    }

    private function avecReprise(int $appel): bool
    {
        return in_array('--resume', $this->lanceur->appels[$appel]['commande'], true);
    }

    public function testUneSessionPerdueEstRejoueeSansReprisePuisLaReponseArrive(): void
    {
        $this->monterAvecEchecs([$this->sessionPerdue()]);
        $this->discussion->envoyer('Premier message');

        $this->discussion->envoyer('Second message');

        self::assertCount(3, $this->lanceur->appels);
        self::assertTrue($this->avecReprise(1), 'le deuxième appel reprend la session enregistrée');
        self::assertFalse($this->avecReprise(2), 'le troisième repart sans --resume');
        self::assertSame(['utilisateur', 'assistant', 'utilisateur', 'assistant'], $this->roles(), 'aucune ligne d\'erreur');
        self::assertSame(self::SESSION, $this->historique->session());
    }

    public function testLeSecondEssaiPorteLesEchangesPrecedentsEtLeMessageUneSeuleFois(): void
    {
        $this->monterAvecEchecs([$this->sessionPerdue()]);
        $this->discussion->envoyer('Premier message');

        $this->discussion->envoyer('Second message');

        $entree = $this->lanceur->appels[2]['entree'];
        self::assertStringContainsString('Premier message', $entree);
        self::assertStringContainsString('Voici ma réponse.', $entree);
        self::assertSame(1, substr_count($entree, 'Second message'));
    }

    public function testUneAutreErreurNEstPasRejoueeEtReste(): void
    {
        $this->monterAvecEchecs([new SortieCommande(1, '', 'Please run /login')]);
        $this->discussion->envoyer('Premier message');

        $this->discussion->envoyer('Second message');

        self::assertCount(2, $this->lanceur->appels, 'pas de second essai');
        self::assertSame(['utilisateur', 'assistant', 'utilisateur', 'erreur'], $this->roles());
    }

    public function testUneSessionPerdueQuiPerdEncoreLaSecondeFoisDonneUneErreur(): void
    {
        $this->monterAvecEchecs([$this->sessionPerdue(), $this->sessionPerdue()]);
        $this->discussion->envoyer('Premier message');

        $this->discussion->envoyer('Second message');

        self::assertCount(3, $this->lanceur->appels, 'un seul rejeu, pas de boucle');
        self::assertSame('erreur', $this->roles()[3]);
    }

    public function testSansSessionEnregistreeLErreurNEstPasRejouee(): void
    {
        $this->lanceur = new LanceurFactice(fn (): SortieCommande => $this->sessionPerdue());
        $this->assembler($this->claude($this->lanceur));

        $this->discussion->envoyer('Premier message');

        self::assertCount(1, $this->lanceur->appels);
        self::assertSame(['utilisateur', 'erreur'], $this->roles());
    }
}
