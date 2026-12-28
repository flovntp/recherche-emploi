<?php

declare(strict_types=1);

namespace App\Tests\Notification;

use App\Notification\MessagePush;
use PHPUnit\Framework\TestCase;

/** L'en-tête Topic : toujours 32 caractères base64url, quel que soit le tag. */
final class TopicPushTest extends TestCase
{
    private function message(string $tag): MessagePush
    {
        return new MessagePush('titre', 'corps', '/offres', $tag);
    }

    /** @return list<string> */
    private function tags(): array
    {
        $tags = ['essai', 'relances', 'recherche-1', 'recherche-12', 'recherche-123'];
        foreach (range(1, 40) as $longueur) {
            $tags[] = str_repeat('a', $longueur);
        }

        return $tags;
    }

    public function testLeTopicEstToujoursValide(): void
    {
        foreach ($this->tags() as $tag) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/D', $this->message($tag)->topic(), $tag);
        }
    }

    public function testLeTopicEstStableEtDistinctParTag(): void
    {
        $topics = array_map(fn (string $tag): string => $this->message($tag)->topic(), $this->tags());

        self::assertSame($topics, array_map(fn (string $tag): string => $this->message($tag)->topic(), $this->tags()));
        self::assertCount(count($topics), array_unique($topics));
    }

    public function testLeTagDuJsonNeChangePas(): void
    {
        self::assertSame('essai', json_decode($this->message('essai')->enJson(), true)['tag']);
    }
}
