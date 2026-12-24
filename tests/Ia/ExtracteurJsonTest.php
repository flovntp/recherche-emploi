<?php

declare(strict_types=1);

namespace App\Tests\Ia;

use App\Ia\ErreurFournisseur;
use App\Ia\ExtracteurJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExtracteurJsonTest extends TestCase
{
    /** @return iterable<string, array{string, array<mixed>}> */
    public static function reponses(): iterable
    {
        yield 'json pur' => ['{"nom":"Camille Exemple"}', ['nom' => 'Camille Exemple']];
        yield 'bloc de code' => ["Voici :\n```json\n{\"ok\": true}\n```\nBonne journée", ['ok' => true]];
        yield 'texte autour' => ['Résultat : {"a": 1, "b": [1, 2]} fin.', ['a' => 1, 'b' => [1, 2]]];
        yield 'accolades dans une chaîne' => ['{"texte": "un } piégeux et \" guillemet"} après', ['texte' => 'un } piégeux et " guillemet']];
        yield 'tableau' => ['Liste : [{"x":1},{"x":2}]', [['x' => 1], ['x' => 2]]];
        yield 'premier bloc invalide ignoré' => ['{pas du json} puis {"bon": "oui"}', ['bon' => 'oui']];
    }

    /**
     * @param array<mixed> $attendu
     */
    #[DataProvider('reponses')]
    public function testExtraitLeJson(string $texte, array $attendu): void
    {
        self::assertSame($attendu, (new ExtracteurJson())->extraire($texte));
    }

    public function testRefuseUneReponseSansJson(): void
    {
        $this->expectException(ErreurFournisseur::class);
        $this->expectExceptionMessage('aucun JSON trouvé');

        (new ExtracteurJson())->extraire('Désolé, je ne peux pas répondre.');
    }

    public function testRefuseUnJsonTronque(): void
    {
        $this->expectException(ErreurFournisseur::class);

        (new ExtracteurJson())->extraire('{"a": 1, "b": ');
    }
}
