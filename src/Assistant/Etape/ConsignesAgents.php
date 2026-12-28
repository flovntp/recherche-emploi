<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Configuration\CoffreSecrets;

/** Consignes de connexion de chaque agent d'IA (texte et commandes à copier). Aucune valeur de secret n'y figure. */
final class ConsignesAgents
{
    private const CONSIGNES = [
        'claude' => [
            'explication' => 'Créez un jeton OAuth valable un an avec cette commande sur le serveur, puis collez-le ci-dessous. Il est gardé en base, sur ce serveur, et n\'est jamais réaffiché.',
            'commandes' => ['claude setup-token'],
            'secret' => CoffreSecrets::CLAUDE_CODE_OAUTH_TOKEN,
        ],
        'codex' => [
            'explication' => 'Il vous faut un compte ChatGPT. Activez d\'abord la connexion par code d\'appareil dans les paramètres de sécurité de ChatGPT. Sur le serveur, lancez la commande de connexion, ouvrez le lien affiché et saisissez sur cette page web le code montré dans le terminal, puis vérifiez la connexion.',
            'commandes' => [
                'docker compose exec -it php codex login --device-auth',
                'docker compose exec php codex login status',
                'codex login --device-auth',
                'codex login status',
            ],
            'libelles' => [
                'Avec Docker : se connecter',
                'Avec Docker : vérifier la connexion',
                'Sans Docker : se connecter',
                'Sans Docker : vérifier la connexion',
            ],
            'secret' => null,
        ],
        'gemini' => [
            'explication' => 'Connectez-vous une fois en lançant gemini sur le serveur, ou renseignez une clé dans le fichier .env du serveur.',
            'commandes' => ['gemini', 'GEMINI_API_KEY=<clé>'],
            'secret' => null,
        ],
        'vibe' => [
            'explication' => 'Créez une clé sur console.mistral.ai, puis collez-la ci-dessous. Elle est gardée en base, sur ce serveur, et n\'est jamais réaffichée.',
            'commandes' => ['MISTRAL_API_KEY=<clé>'],
            'secret' => CoffreSecrets::MISTRAL_API_KEY,
        ],
    ];

    private const VIDE = ['explication' => '', 'commandes' => [], 'secret' => null];

    /** @return array{explication: string, commandes: list<string>, libelles?: list<string>, secret: ?string} */
    public static function pour(string $identifiant): array
    {
        return self::CONSIGNES[$identifiant] ?? self::VIDE;
    }

    /** Nom du secret saisissable dans l'assistant pour cet agent, ou null (Codex et Gemini se connectent sur le serveur). */
    public static function secret(string $identifiant): ?string
    {
        return self::pour($identifiant)['secret'];
    }
}
