<?php

declare(strict_types=1);

namespace App\Tests\Discussion;

use App\Configuration\CoffreSecrets;
use App\Ia\SortieCommande;
use App\Tests\Support\LanceurFactice;
use App\Tests\Support\Montage;
use PHPUnit\Framework\Attributes\DataProvider;

/** R46 : aucun secret dans le fil, l'historique en base, le prompt envoyé ni les messages d'erreur. Clés et jetons fictifs. */
final class DiscussionSecretsTest extends BaseDiscussionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->service(CoffreSecrets::class)->enregistrer(CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN, self::JETON_FICTIF);
    }

    /** @return iterable<string, array{string}> */
    public static function messagesAvecUneCle(): iterable
    {
        yield 'jeton enregistré' => ['Voici mon jeton : '.self::JETON_FICTIF];
        yield 'clé maîtresse fictive' => ['Ma clé : '.Montage::CLE_FICTIVE];
        yield 'clé de forme sk-' => ['Voici ma clé : sk-EXEMPLE-0000'];
    }

    #[DataProvider('messagesAvecUneCle')]
    public function testUnMessageAvecUneCleEstMasqueNonConserveEtRenvoieVersReglages(string $message): void
    {
        $this->monter();

        $this->discussion->envoyer($message);

        self::assertSame(['secret', 'assistant'], $this->roles());
        self::assertSame([], $this->lanceur->appels, 'rien n\'est envoyé à l\'IA');
        $enBase = $this->texteEnBase();
        foreach ([self::JETON_FICTIF, Montage::CLE_FICTIVE, 'sk-EXEMPLE-0000'] as $secret) {
            self::assertStringNotContainsString($secret, $enBase);
        }
        self::assertStringContainsString('Réglages', $this->historique->messages()[1]->getTexte());
    }

    public function testLaReponseDeLIAEtLesErreursNeLaissentPasPasserLeJeton(): void
    {
        $this->monter(null, 'Votre jeton est '.self::JETON_FICTIF.', gardez-le.');
        $this->discussion->envoyer('Bonjour');
        $this->lanceur = new LanceurFactice(static fn (): SortieCommande => new SortieCommande(1, '', 'Invalid token '.self::JETON_FICTIF));
        $this->assembler($this->claude($this->lanceur));
        $this->discussion->envoyer('Encore un message');

        $fil = implode("\n", array_map(static fn ($m): string => $m->getTexte(), $this->historique->messages()));
        self::assertStringNotContainsString(self::JETON_FICTIF, $fil);
        self::assertStringNotContainsString(self::JETON_FICTIF, $this->texteEnBase());
        self::assertStringContainsString('•••', $fil);
        self::assertSame(['utilisateur', 'assistant', 'utilisateur', 'erreur'], $this->roles());
    }

    public function testLePromptEtLaCommandeNeContiennentAucunSecret(): void
    {
        $this->monter();

        $this->discussion->envoyer('Bonjour');
        $appel = $this->lanceur->appels[0];

        $visible = implode("\n", $appel['commande'])."\n".$appel['entree'];
        self::assertStringNotContainsString(self::JETON_FICTIF, $visible);
        self::assertStringNotContainsString(Montage::CLE_FICTIVE, $visible);
        self::assertSame(self::JETON_FICTIF, $appel['env']['CLAUDE_CODE_OAUTH_TOKEN'], 'le jeton ne passe que par l\'environnement de la CLI');
    }
}
