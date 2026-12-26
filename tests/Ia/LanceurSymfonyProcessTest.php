<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\ErreurFournisseur;
use App\Ia\LanceurSymfonyProcess;
use PHPUnit\Framework\TestCase;

/** Vrais processus, avec l'interpréteur PHP comme faux binaire de CLI. */
final class LanceurSymfonyProcessTest extends TestCase
{
    public function testTransmetLEntreeParStdinEtRecupereLaSortie(): void
    {
        $sortie = (new LanceurSymfonyProcess())->lancer('Faux', [PHP_BINARY, '-r', 'echo strtoupper(stream_get_contents(STDIN));'], 'bonjour', 10);

        self::assertTrue($sortie->reussie());
        self::assertSame('BONJOUR', $sortie->sortie);
    }

    public function testTransmetLEnvironnementEtLeCodeDeSortie(): void
    {
        $sortie = (new LanceurSymfonyProcess())->lancer(
            'Faux',
            [PHP_BINARY, '-r', 'fwrite(STDERR, getenv("JETON_FICTIF")); exit(3);'],
            '',
            10,
            ['JETON_FICTIF' => 'abc', 'XDEBUG_MODE' => 'off'], // Xdebug actif écrirait sur stderr
        );

        self::assertSame(3, $sortie->code);
        self::assertSame('abc', $sortie->erreurs);
    }

    public function testBinaireIntrouvable(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('introuvable');

        (new LanceurSymfonyProcess())->lancer('Faux', ['programme-qui-n-existe-pas-vntp'], '', 5);
    }

    public function testDelaiDepasse(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('n\'a pas répondu en 1 secondes');

        (new LanceurSymfonyProcess())->lancer('Faux', [PHP_BINARY, '-r', 'sleep(10);'], '', 1);
    }

    public function testResoudreRefuseUnCheminNonExecutable(): void
    {
        $lanceur = new LanceurSymfonyProcess();

        self::assertNull($lanceur->resoudre('/chemin/inexistant/claude'));
        self::assertNull($lanceur->resoudre('  '));
        self::assertSame(PHP_BINARY, $lanceur->resoudre(PHP_BINARY));
    }
}
