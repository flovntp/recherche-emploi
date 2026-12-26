<?php

declare(strict_types=1);

namespace App\Mcp\Serveur;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Passage entre HttpFoundation (Symfony) et PSR-7 (SDK MCP), dans les deux sens. */
class PontPsr7
{
    private readonly PsrHttpFactory $versPsr;
    private readonly HttpFoundationFactory $versSymfony;

    public function __construct()
    {
        $usine = new Psr17Factory();
        $this->versPsr = new PsrHttpFactory($usine, $usine, $usine, $usine);
        $this->versSymfony = new HttpFoundationFactory();
    }

    public function requete(Request $requete): ServerRequestInterface
    {
        return $this->versPsr->createRequest($requete);
    }

    public function reponse(ResponseInterface $reponse): Response
    {
        return $this->versSymfony->createResponse($reponse);
    }
}
