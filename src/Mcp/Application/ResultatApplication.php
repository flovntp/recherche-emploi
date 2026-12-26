<?php

declare(strict_types=1);

namespace App\Mcp\Application;

use App\Mcp\Proposition\EtatElement;

/** Ce qui est arrivé à chaque élément d'une proposition appliquée. */
final readonly class ResultatApplication
{
    /** @param list<array{position: int, titre: string, etat: EtatElement, message: ?string}> $lignes */
    public function __construct(public int $propositionId, public array $lignes)
    {
    }

    public function nombre(EtatElement $etat): int
    {
        return count(array_filter($this->lignes, static fn (array $l): bool => $etat === $l['etat']));
    }
}
