<?php

declare(strict_types=1);

namespace App\Bibliotheque;

/**
 * Un message du cadre « Postuler », gardé dans le flashbag sous TYPE_FLASH le temps de la redirection. Si une autre page
 * le consomme avant le cadre, son bandeau en affiche le texte.
 */
final class MessagePostuler implements \Stringable
{
    public const TYPE_FLASH = 'postuler';

    private function __construct(public readonly string $type, public readonly string $texte)
    {
    }

    public static function succes(string $texte): self
    {
        return new self('succes', $texte);
    }

    public static function erreur(string $texte): self
    {
        return new self('erreur', $texte);
    }

    public static function info(string $texte): self
    {
        return new self('info', $texte);
    }

    public function __toString(): string
    {
        return $this->texte;
    }
}
