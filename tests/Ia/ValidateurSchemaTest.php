<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\ErreurFournisseur;
use App\Ia\ValidateurSchema;
use App\Profil\SchemasProfil;
use PHPUnit\Framework\TestCase;

final class ValidateurSchemaTest extends TestCase
{
    public function testAccepteUneReponseConforme(): void
    {
        (new ValidateurSchema())->valider(
            ['questions' => [['texte' => 'Quand ?', 'champ' => 'dates', 'experience' => 0], ['texte' => 'Et ?', 'champ' => 'resume']]],
            SchemasProfil::questions(),
        );

        $this->addToAssertionCount(1);
    }

    public function testSignaleUneCleManquante(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('« réponse.questions » est manquant');

        (new ValidateurSchema())->valider(['autre' => []], SchemasProfil::questions());
    }

    public function testSignaleUnMauvaisTypeImbrique(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('réponse.questions[0].texte');

        (new ValidateurSchema())->valider(['questions' => [['texte' => 12, 'champ' => 'dates']]], SchemasProfil::questions());
    }

    public function testSignaleUneValeurHorsEnumeration(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('doit valoir l\'une de');

        (new ValidateurSchema())->valider(['questions' => [['texte' => 'Q', 'champ' => 'inconnu']]], SchemasProfil::questions());
    }

    public function testAccepteNullQuandLeSchemaLePermet(): void
    {
        $erreurs = (new ValidateurSchema())->erreurs(null, ['type' => ['string', 'null']], 'x');

        self::assertSame([], $erreurs);
    }
}
