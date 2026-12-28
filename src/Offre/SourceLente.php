<?php

declare(strict_types=1);

namespace App\Offre;

/**
 * Source dont un appel dure plusieurs minutes (recherche par l'IA) : rechercher() ne se lance que dans la veille
 * planifiée. Ailleurs (requête web, guidage), ExecutionRecherche n'appelle que enCache().
 */
interface SourceLente extends SourceCadencee
{
}
