<?php

declare(strict_types=1);

namespace App\Offre;

/**
 * Marqueur : la source comprend le langage naturel et reçoit tous les intitulés d'une recherche en une seule requête,
 * reliés par « ou » (un appel de plusieurs minutes ne se répète pas par intitulé).
 */
interface RegroupeLesIntitules extends SourceOffres
{
}
