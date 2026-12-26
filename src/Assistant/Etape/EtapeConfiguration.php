<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\EtapeAssistant;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Une étape de l'assistant : une classe par étape, qui prépare les données de son écran. */
#[AutoconfigureTag(EtapeConfiguration::TAG)]
interface EtapeConfiguration
{
    public const TAG = 'app.etape_assistant';

    public function etape(): EtapeAssistant;

    /** @return array<string, mixed> variables du gabarit assistant/etape_N.html.twig */
    public function donnees(): array;
}
