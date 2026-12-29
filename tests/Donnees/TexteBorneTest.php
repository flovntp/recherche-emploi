<?php

declare(strict_types=1);

namespace App\Tests\Donnees;

use App\Donnees\TexteBorne;
use PHPUnit\Framework\TestCase;

final class TexteBorneTest extends TestCase
{
    public function testNullResteNull(): void
    {
        self::assertNull(TexteBorne::raccourcir(null, 10));
    }

    public function testUnTexteQuiTientResteIntact(): void
    {
        self::assertSame('Développeur', TexteBorne::raccourcir('Développeur', 11));
        self::assertSame('', TexteBorne::raccourcir('', 10));
    }

    public function testUnTexteTropLongEstCoupeAMaximumMoinsUnCaractereEtTermineParDesPointsDeSuspension(): void
    {
        $coupe = TexteBorne::raccourcir(str_repeat('é', 50), 10);

        self::assertSame(str_repeat('é', 9).'…', $coupe);
        self::assertSame(10, mb_strlen((string) $coupe));
    }

    public function testLeNulEstRetire(): void
    {
        self::assertSame('AcmeCorp', TexteBorne::raccourcir("Acme\0Corp", 50));
    }

    public function testUnOctetUtf8InvalideEstRepare(): void
    {
        $repare = (string) TexteBorne::raccourcir("Exemple\xC3 ville\xFF", 50);

        self::assertTrue(mb_check_encoding($repare, 'UTF-8'));
        self::assertStringContainsString('Exemple', $repare);
        self::assertStringContainsString('ville', $repare);
    }

    public function testLaCoupureNeCasseJamaisUnCaractereMultioctet(): void
    {
        $coupe = (string) TexteBorne::raccourcir(str_repeat('€', 100)."\xFF".str_repeat('😀', 100), 40);

        self::assertTrue(mb_check_encoding($coupe, 'UTF-8'));
        self::assertLessThanOrEqual(40, mb_strlen($coupe));
    }

    public function testUnIdentifiantCourtResteIntact(): void
    {
        self::assertSame('offre-123', TexteBorne::identifiant('offre-123'));
    }

    public function testUnIdentifiantALaLimiteResteIntact(): void
    {
        $id = str_repeat('a', 200);

        self::assertSame($id, TexteBorne::identifiant($id));
    }

    public function testUnIdentifiantTropLongDevientUnHachagePrefixe(): void
    {
        $id = TexteBorne::identifiant(str_repeat('a', 201));

        self::assertStringStartsWith('sha256:', $id);
        self::assertLessThanOrEqual(200, strlen($id));
    }

    public function testLeHachageEstStableEtDistingueLesIdentifiants(): void
    {
        $a = str_repeat('a', 5000);
        $b = str_repeat('a', 4999).'b';

        self::assertSame(TexteBorne::identifiant($a), TexteBorne::identifiant($a));
        self::assertNotSame(TexteBorne::identifiant($a), TexteBorne::identifiant($b));
    }

    public function testLaLimiteDeLIdentifiantEstConfigurable(): void
    {
        self::assertStringStartsWith('sha256:', TexteBorne::identifiant(str_repeat('a', 31), 30));
        self::assertSame(str_repeat('a', 30), TexteBorne::identifiant(str_repeat('a', 30), 30));
    }
}
