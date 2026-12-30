<?php

declare(strict_types=1);

namespace App\Discussion;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** Ce dont on parle, hors CV adapté : « offre:ID », « candidature:ID » ou « page:CLE ». */
#[Exclude]
final readonly class SujetDiscussion
{
    public const OFFRE = 'offre';
    public const CANDIDATURE = 'candidature';
    private const PAGE = 'page';
    /** Neuf chiffres au plus : l'identifiant tient dans un entier de la base. */
    private const FORME = '/\A(?:(offre|candidature):([1-9][0-9]{0,8})|page:([a-z-]+))\z/';

    private function __construct(
        public string $type,
        public ?int $id = null,
        public ?PageDiscussion $page = null,
    ) {
    }

    /** Null si la chaîne n'a pas exactement une des formes attendues. */
    public static function lire(string $valeur): ?self
    {
        if (1 !== preg_match(self::FORME, $valeur, $morceaux)) {
            return null;
        }
        if (isset($morceaux[3])) {
            $page = PageDiscussion::tryFrom($morceaux[3]);

            return null === $page ? null : new self(self::PAGE, page: $page);
        }

        return new self($morceaux[1], (int) $morceaux[2]);
    }

    public static function offre(int $id): self
    {
        return new self(self::OFFRE, $id);
    }

    public function versChaine(): string
    {
        return $this->type.':'.($this->page?->value ?? $this->id);
    }
}
