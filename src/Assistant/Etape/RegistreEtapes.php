<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\EtapeAssistant;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Les étapes taguées, retrouvées par numéro. Les étapes « bientôt » n'ont pas de classe : leurs données sont vides. */
class RegistreEtapes
{
    /** @var array<int, EtapeConfiguration> */
    private array $parNumero = [];

    /** @param iterable<EtapeConfiguration> $etapes */
    public function __construct(#[AutowireIterator(EtapeConfiguration::TAG)] iterable $etapes)
    {
        foreach ($etapes as $etape) {
            $this->parNumero[$etape->etape()->value] = $etape;
        }
    }

    public function pour(EtapeAssistant $etape): ?EtapeConfiguration
    {
        return $this->parNumero[$etape->value] ?? null;
    }

    /** @return array<string, mixed> */
    public function donnees(EtapeAssistant $etape): array
    {
        return $this->pour($etape)?->donnees() ?? [];
    }
}
