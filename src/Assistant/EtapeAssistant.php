<?php

declare(strict_types=1);

namespace App\Assistant;

/** Les six étapes de la configuration. Les étapes 5 et 6 sont facultatives : elles ne bloquent rien. */
enum EtapeAssistant: int
{
    case Fournisseur = 1;
    case Profil = 2;
    case Sources = 3;
    case Recherche = 4;
    case Installation = 5;
    case Mcp = 6;

    /** Dernière étape qui compte pour « configuration complète ». */
    private const DERNIERE_REQUISE = 4;

    public function libelle(): string
    {
        return match ($this) {
            self::Fournisseur => 'Agent IA',
            self::Profil => 'Profil',
            self::Sources => 'Sources d\'offres',
            self::Recherche => 'Première recherche',
            self::Installation => 'Application et notifications',
            self::Mcp => 'Branchement dans Claude (MCP)',
        };
    }

    public function facultative(): bool
    {
        return $this->value > self::DERNIERE_REQUISE;
    }

    public function precedente(): ?self
    {
        return self::tryFrom($this->value - 1);
    }

    public function suivante(): ?self
    {
        return self::tryFrom($this->value + 1);
    }

    /** @return list<self> les étapes qui comptent pour « configuration complète » */
    public static function requises(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $e): bool => !$e->facultative()));
    }
}
