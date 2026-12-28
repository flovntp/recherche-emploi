<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Notification\MessagePush;
use App\Offre\Offre;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessagePushTest extends TestCase
{
    public function testFormatDuMessageLuParLeServiceWorker(): void
    {
        $message = new MessagePush('3 nouvelles offres de PHP', 'corps', '/offres?recherche=12', 'recherche-12');

        self::assertSame([
            'titre' => '3 nouvelles offres de PHP',
            'corps' => 'corps',
            'url' => '/offres?recherche=12',
            'icone' => '/icones/icone-192.png',
            'badge' => '/icones/icone-192.png',
            'tag' => 'recherche-12',
        ], json_decode($message->enJson(), true));
    }

    /** @return iterable<string, array{string}> */
    public static function adressesRefusees(): iterable
    {
        yield 'autre origine' => ['https://exemple.invalid/offres'];
        yield 'sans origine explicite' => ['//exemple.invalid/offres'];
        yield 'chemin relatif' => ['offres'];
        yield 'schéma javascript' => ['javascript:alert(1)'];
    }

    #[DataProvider('adressesRefusees')]
    public function testSeulUnCheminDeLAppliEstAccepte(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MessagePush('titre', 'corps', $url, 'tag');
    }

    public function testLeCorpsCiteLesPremieresOffres(): void
    {
        $offres = array_map(
            static fn (int $i): Offre => new Offre('empreinte-'.$i, 'Poste '.$i, new \DateTimeImmutable('2026-12-27 10:00:00')),
            [1, 2, 3, 4, 5],
        );

        $message = MessagePush::nouvellesOffres('Mon titre', 7, $offres, '/offres?recherche=7');

        self::assertSame('5 nouvelles offres de Mon titre', $message->titre);
        self::assertSame("Poste 1\nPoste 2\nPoste 3\n… et 2 de plus", $message->corps);
        self::assertSame('recherche-7', $message->tag);
    }
}
