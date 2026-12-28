<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Transport HTTP du serveur MCP avec la protection DNS rebinding et l'Origin du SDK, réglées pour l'instance :
 * localhost, 127.0.0.1, l'hôte de DEFAULT_URI (l'adresse Tailscale, en général) et MCP_HOTES_AUTORISES.
 */
class TransportHttp
{
    private const HOTES_LOCAUX = ['localhost', '127.0.0.1', '[::1]'];

    public function __construct(
        private readonly string $adresseBase,
        private readonly string $hotesSupplementaires = '',
    ) {
    }

    public function creer(ServerRequestInterface $requete): StreamableHttpTransport
    {
        $usine = new Psr17Factory();
        $origines = $this->origines();
        $intergiciels = [new CorsMiddleware($origines), new DnsRebindingProtectionMiddleware($this->hotes(), $origines, $usine, $usine)];

        return new StreamableHttpTransport($requete, $usine, $usine, null, $intergiciels);
    }

    /** Vrai si /mcp accepte les requêtes adressées à cet hôte (nom sans port). */
    public function accepte(string $hote): bool
    {
        return in_array(strtolower($hote), $this->hotes(), true);
    }

    /** @return list<string> */
    public function hotes(): array
    {
        $hotes = self::HOTES_LOCAUX;
        $hoteBase = parse_url($this->adresseBase, \PHP_URL_HOST);
        if (is_string($hoteBase) && '' !== $hoteBase) {
            $hotes[] = $hoteBase;
        }
        foreach (explode(',', $this->hotesSupplementaires) as $hote) {
            if ('' !== trim($hote)) {
                $hotes[] = trim($hote);
            }
        }

        return array_values(array_unique(array_map('strtolower', $hotes)));
    }

    /** @return list<string> origines (schéma, hôte et port) acceptées en plus de la même origine */
    public function origines(): array
    {
        $partie = parse_url($this->adresseBase);
        if (!is_array($partie) || !isset($partie['scheme'], $partie['host'])) {
            return [];
        }

        return [strtolower($partie['scheme'].'://'.$partie['host'].(isset($partie['port']) ? ':'.$partie['port'] : ''))];
    }
}
