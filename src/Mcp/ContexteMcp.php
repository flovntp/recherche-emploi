<?php

declare(strict_types=1);

namespace App\Mcp;

/** D'où viennent les appels de la requête ou du processus en cours : noté sur chaque proposition déposée. */
class ContexteMcp
{
    public const ORIGINE_HTTP = 'mcp-http';
    public const ORIGINE_STDIO = 'mcp-stdio';

    private string $origine = self::ORIGINE_HTTP;

    public function definirOrigine(string $origine): void
    {
        $this->origine = $origine;
    }

    public function origine(): string
    {
        return $this->origine;
    }
}
